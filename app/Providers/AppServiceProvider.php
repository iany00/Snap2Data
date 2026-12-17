<?php

declare(strict_types=1);

namespace App\Providers;

use Anthropic\Client;
use Anthropic\Messages\OutputConfig\Effort;
use App\Demo\CostBudget;
use App\Demo\ImageIntake;
use App\Demo\JobStore;
use App\Demo\OutcomePresenter;
use App\Extraction\Cascade\Cascade;
use App\Extraction\Claude\ClaudeExtractionClient;
use App\Extraction\Claude\ExtractionClient;
use App\Extraction\Claude\ModelCatalog;
use App\Extraction\Claude\Prompts;
use App\Extraction\Support\Nanodollars;
use App\Extraction\Validation\Tolerances;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Http\Request;
use Illuminate\Redis\Connections\PhpRedisConnection;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Everything read from config/snap2data.php is read here: the classes in
        // app/Extraction never touch the framework (tests/Arch enforces it).
        $this->app->singleton(ModelCatalog::class, function (): ModelCatalog {
            /** @var array<string, array{id: string, label: string, input_nano_per_token: int, output_nano_per_token: int}> $models */
            $models = config('snap2data.models');

            return new ModelCatalog(
                $models,
                config()->integer('snap2data.claude.max_tokens'),
                config()->integer('snap2data.image.reserve_input_tokens'),
            );
        });

        $this->app->singleton(Tolerances::class, fn (): Tolerances => new Tolerances(
            lineMinorUnits: config()->integer('snap2data.tolerances.line_minor_units'),
            totalMinorUnits: config()->integer('snap2data.tolerances.total_minor_units'),
            timesheetLineMinutes: config()->integer('snap2data.tolerances.timesheet_line_minutes'),
            timesheetTotalMinutes: config()->integer('snap2data.tolerances.timesheet_total_minutes'),
            maxMinutesPerDay: config()->integer('snap2data.tolerances.max_minutes_per_day'),
        ));

        $this->app->singleton(Prompts::class, fn (): Prompts => new Prompts(resource_path('prompts')));

        $this->app->singleton(ImageIntake::class, fn (): ImageIntake => new ImageIntake(
            config()->integer('snap2data.image.max_bytes'),
            config()->integer('snap2data.image.max_pixels'),
            config()->integer('snap2data.image.max_long_edge'),
            config()->integer('snap2data.image.jpeg_quality'),
        ));

        $this->app->singleton(Client::class, fn (): Client => new Client(
            apiKey: is_string($key = config('snap2data.claude.api_key')) && $key !== '' ? $key : null,
            requestOptions: [
                // On the SDK, not on a Guzzle client of our own: the SDK can then
                // tell a timeout (charged at the worst case) from other errors.
                'timeout' => config()->float('snap2data.claude.timeout_seconds'),
                'maxRetries' => 0, // ClaudeExtractionClient retries, and never on a timeout
            ],
        ));

        $this->app->bind(ExtractionClient::class, fn (Application $app): ClaudeExtractionClient => new ClaudeExtractionClient(
            $app->make(Client::class),
            $app->make(ModelCatalog::class),
            $app->make(Prompts::class),
            config()->integer('snap2data.claude.max_tokens'),
            Effort::from(config()->string('snap2data.claude.effort')),
            config()->integer('snap2data.claude.max_retries'),
        ));

        $this->app->bind(Cascade::class, fn (Application $app): Cascade => new Cascade(
            $app->make(ExtractionClient::class),
            $app->make(ModelCatalog::class),
            $app->make(Tolerances::class),
        ));

        $this->app->bind(CostBudget::class, fn (): CostBudget => new CostBudget(
            self::redis(),
            Nanodollars::fromUsd(config()->float('snap2data.budget.daily_usd')),
        ));

        $this->app->bind(JobStore::class, fn (): JobStore => new JobStore(
            self::redis(),
            config()->integer('snap2data.job_ttl_seconds'),
        ));

        $this->app->bind(OutcomePresenter::class, fn (Application $app): OutcomePresenter => new OutcomePresenter(
            $app->make(ModelCatalog::class),
            $app->make(Prompts::class),
            config()->boolean('snap2data.debug'),
        ));
    }

    /**
     * The budget's Lua scripts use phpredis' eval() (REDIS_CLIENT=phpredis);
     * the Docker image ships the extension.
     */
    private static function redis(): PhpRedisConnection
    {
        return Redis::connection();
    }

    public function boot(): void
    {
        // Keys use a hash of the IP, never the IP itself.
        $ipKey = fn (Request $request): string => hash_hmac('sha256', (string) $request->ip(), config()->string('app.key'));
        $tooMany = fn (string $message) => fn () => response()->json(['error' => 'rate_limited', 'message' => $message], 429);

        RateLimiter::for('uploads', fn (Request $request): array => [
            Limit::perHour(config()->integer('snap2data.rate_limits.uploads_per_hour'))
                ->by('h:'.$ipKey($request))
                ->response($tooMany('Upload limit reached for this hour. The sample images still work.')),
            Limit::perDay(config()->integer('snap2data.rate_limits.uploads_per_day'))
                ->by('d:'.$ipKey($request))
                ->response($tooMany('Upload limit reached for today. The sample images still work.')),
        ]);

        RateLimiter::for('validate', fn (Request $request): Limit => Limit::perMinute(config()->integer('snap2data.rate_limits.validate_per_minute'))
            ->by('v:'.$ipKey($request))
            ->response($tooMany('Too many requests.')));
    }
}
