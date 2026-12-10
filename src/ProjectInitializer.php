<?php

declare(strict_types=1);

namespace Rhordeiev\PhpProjectSetup;

use RuntimeException;

final readonly class ProjectInitializer
{
    public function __construct(
        private string $packageRoot,
    ) {}

    public function init(
        string $dir,
        ?bool $laravelFlag = null,
        ?bool $existingFlag = null,
        bool $force = false,
    ): InitResult {
        $composer = $this->readComposerJson($dir);
        $isLaravel = $laravelFlag ?? (
            $this->hasDependency($composer, 'laravel/framework')
            || $this->hasDependency($composer, 'larastan/larastan')
        );
        $hasExistingCode = is_dir($dir.'/app')
            || is_dir($dir.'/src')
            || is_file($dir.'/phpstan.neon')
            || is_file($dir.'/phpstan.neon.dist');
        $isExisting = $existingFlag ?? $hasExistingCode;

        $pintContent = $this->readFileOrFail($this->packageRoot.'/pint.json');
        $pint = $this->writeIfNeeded($dir.'/pint.json', $pintContent, $force);

        $hasLarastan = $this->hasDependency($composer, 'larastan/larastan');
        $phpstanPath = $dir.'/phpstan.neon';
        $phpstan = $this->writeIfNeeded(
            $phpstanPath,
            $this->buildPhpstanConfig($isLaravel, $hasLarastan, false),
            $force,
        );

        $baselined = false;
        $phpstanBin = $dir.'/vendor/bin/phpstan';

        if ($isExisting && $phpstan === 'written' && is_file($phpstanBin)) {
            $command = sprintf(
                'cd %s && php vendor/bin/phpstan analyse --generate-baseline --no-progress --memory-limit=512M 2>&1',
                escapeshellarg($dir),
            );
            $output = [];
            $exitCode = 1;
            exec($command, $output, $exitCode);

            if ($exitCode === 0 && is_file($dir.'/phpstan-baseline.neon')) {
                $this->writeOrFail(
                    $phpstanPath,
                    $this->buildPhpstanConfig($isLaravel, $hasLarastan, true),
                );
                $baselined = true;
            }
        }

        $scriptsUpdated = $this->updateComposerScripts($dir, $composer);

        return new InitResult(
            pint: $pint,
            phpstan: $phpstan,
            scriptsUpdated: $scriptsUpdated,
            baselined: $baselined,
            needsLarastan: $isLaravel && ! $hasLarastan,
        );
    }

    private function buildPhpstanConfig(
        bool $isLaravel,
        bool $hasLarastan,
        bool $hasBaseline,
    ): string {
        $includes = [];

        if ($isLaravel && $hasLarastan) {
            $includes[] = '    - vendor/larastan/larastan/extension.neon';
        }

        $includes[] = '    - vendor/phpstan/phpstan-strict-rules/rules.neon';
        $includes[] = $isLaravel
            ? '    - vendor/rhordeiev/php-project-setup/phpstan-laravel.neon'
            : '    - vendor/rhordeiev/php-project-setup/phpstan.neon';

        if ($hasBaseline) {
            $includes[] = '    - phpstan-baseline.neon';
        }

        $path = $isLaravel ? 'app' : 'src';

        return implode("\n", [
            'includes:',
            ...$includes,
            '',
            'parameters:',
            '    paths:',
            "        - {$path}",
            '',
        ]);
    }

    /**
     * @return array<string, mixed>|null
     */
    private function readComposerJson(string $dir): ?array
    {
        $path = $dir.'/composer.json';

        if (! is_file($path)) {
            return null;
        }

        $decoded = json_decode($this->readFileOrFail($path), true);

        if (! is_array($decoded)) {
            return null;
        }

        $result = [];

        foreach ($decoded as $key => $value) {
            if (is_string($key)) {
                $result[$key] = $value;
            }
        }

        return $result;
    }

    /**
     * @param  array<string, mixed>|null  $composer
     */
    private function hasDependency(?array $composer, string $package): bool
    {
        if ($composer === null) {
            return false;
        }

        foreach (['require', 'require-dev'] as $section) {
            $deps = $composer[$section] ?? null;

            if (is_array($deps) && array_key_exists($package, $deps)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  array<string, mixed>|null  $composer
     */
    private function updateComposerScripts(string $dir, ?array $composer): bool
    {
        if ($composer === null) {
            return false;
        }

        $existingScripts = $composer['scripts'] ?? [];
        $scripts = is_array($existingScripts) ? $existingScripts : [];
        $changed = false;

        foreach ([
            'check:style' => 'pint --test',
            'fix:style' => 'pint',
            'check:types' => 'phpstan analyse --no-progress --memory-limit=512M',
        ] as $name => $command) {
            if (! array_key_exists($name, $scripts)) {
                $scripts[$name] = $command;
                $changed = true;
            }
        }

        if (! $changed) {
            return false;
        }

        $composer['scripts'] = $scripts;
        $encoded = json_encode($composer, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);

        if ($encoded === false) {
            throw new RuntimeException('Failed to encode composer.json');
        }

        $this->writeOrFail($dir.'/composer.json', $encoded."\n");

        return true;
    }

    private function writeIfNeeded(string $path, string $content, bool $force): string
    {
        if (is_file($path) && ! $force) {
            return 'skipped';
        }

        $this->writeOrFail($path, $content);

        return 'written';
    }

    private function readFileOrFail(string $path): string
    {
        $content = file_get_contents($path);

        if ($content === false) {
            throw new RuntimeException("Unable to read {$path}");
        }

        return $content;
    }

    private function writeOrFail(string $path, string $content): void
    {
        if (file_put_contents($path, $content) === false) {
            throw new RuntimeException("Unable to write {$path}");
        }
    }
}
