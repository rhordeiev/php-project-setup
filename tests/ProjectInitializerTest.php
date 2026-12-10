<?php

declare(strict_types=1);

namespace Rhordeiev\PhpProjectSetup\Tests;

use PHPUnit\Framework\TestCase;
use Rhordeiev\PhpProjectSetup\ProjectInitializer;

final class ProjectInitializerTest extends TestCase
{
    /** @var list<string> */
    private array $tempDirs = [];

    protected function tearDown(): void
    {
        foreach ($this->tempDirs as $dir) {
            $this->removeDir($dir);
        }

        $this->tempDirs = [];
    }

    public function test_scaffolds_plain_php_project(): void
    {
        $dir = $this->makeTempDir();
        file_put_contents($dir.'/composer.json', json_encode(['name' => 'demo/app'], JSON_PRETTY_PRINT));

        $initializer = new ProjectInitializer(dirname(__DIR__));
        $result = $initializer->init(dir: $dir, existingFlag: false);

        self::assertSame('written', $result->pint);
        self::assertSame('written', $result->phpstan);
        self::assertTrue($result->scriptsUpdated);
        self::assertFalse($result->needsLarastan);

        $phpstan = (string) file_get_contents($dir.'/phpstan.neon');
        self::assertStringContainsString('vendor/rhordeiev/php-project-setup/phpstan.neon', $phpstan);
        self::assertStringContainsString('        - src', $phpstan);

        $pint = (string) file_get_contents($dir.'/pint.json');
        self::assertStringContainsString('"declare_strict_types": true', $pint);
    }

    public function test_scaffolds_laravel_project_with_larastan_and_eloquent_preset(): void
    {
        $dir = $this->makeTempDir();
        file_put_contents(
            $dir.'/composer.json',
            json_encode([
                'name' => 'demo/laravel-app',
                'require' => ['laravel/framework' => '^13.0'],
                'require-dev' => ['larastan/larastan' => '^3.0'],
            ], JSON_PRETTY_PRINT),
        );

        $initializer = new ProjectInitializer(dirname(__DIR__));
        $result = $initializer->init(dir: $dir, existingFlag: false);

        self::assertSame('written', $result->phpstan);
        self::assertFalse($result->needsLarastan);

        $phpstan = (string) file_get_contents($dir.'/phpstan.neon');
        self::assertStringContainsString('vendor/larastan/larastan/extension.neon', $phpstan);
        self::assertStringContainsString('vendor/rhordeiev/php-project-setup/phpstan-laravel.neon', $phpstan);
        self::assertStringContainsString('        - app', $phpstan);
    }

    public function test_phpstan_preset_catches_loose_comparison_mixed_cast_and_non_exhaustive_match(): void
    {
        $dir = $this->makeTempDir();
        $packageRoot = dirname(__DIR__);

        file_put_contents(
            $dir.'/Probe.php',
            <<<'PHP'
            <?php

            declare(strict_types=1);

            enum ProbeMode: string
            {
                case A = 'a';
                case B = 'b';
            }

            final class Probe
            {
                public function check(mixed $input, ProbeMode $mode): string
                {
                    if ($input == 'x') {
                        return (string) $input;
                    }

                    return match ($mode) {
                        ProbeMode::A => 'a',
                    };
                }
            }
            PHP,
        );

        file_put_contents(
            $dir.'/phpstan.neon',
            implode("\n", [
                'includes:',
                "    - {$packageRoot}/vendor/phpstan/phpstan-strict-rules/rules.neon",
                "    - {$packageRoot}/phpstan.neon",
                'parameters:',
                '    paths:',
                '        - Probe.php',
                '',
            ]),
        );

        $command = sprintf(
            'php %s analyse -c %s --no-progress --error-format=json 2>/dev/null',
            escapeshellarg($packageRoot.'/vendor/bin/phpstan'),
            escapeshellarg($dir.'/phpstan.neon'),
        );
        $lines = [];
        $exitCode = 0;
        exec($command, $lines, $exitCode);

        $raw = implode("\n", $lines);
        $jsonStart = strpos($raw, '{');
        self::assertNotFalse($jsonStart);
        $decoded = json_decode(substr($raw, $jsonStart), true);
        self::assertIsArray($decoded);
        self::assertSame(1, $exitCode);

        $identifiers = [];
        $files = $decoded['files'] ?? [];
        self::assertIsArray($files);

        foreach ($files as $fileReport) {
            if (! is_array($fileReport) || ! is_array($fileReport['messages'] ?? null)) {
                continue;
            }

            foreach ($fileReport['messages'] as $message) {
                if (is_array($message) && is_string($message['identifier'] ?? null)) {
                    $identifiers[] = $message['identifier'];
                }
            }
        }

        self::assertContains('equal.notAllowed', $identifiers);
        self::assertContains('cast.string', $identifiers);
        self::assertContains('match.unhandled', $identifiers);
    }

    private function makeTempDir(): string
    {
        $dir = sys_get_temp_dir().'/php-project-setup-test-'.bin2hex(random_bytes(6));
        mkdir($dir, 0777, true);
        $this->tempDirs[] = $dir;

        return $dir;
    }

    private function removeDir(string $dir): void
    {
        if (! is_dir($dir)) {
            return;
        }

        $entries = scandir($dir);

        if ($entries === false) {
            return;
        }

        foreach ($entries as $entry) {
            if ($entry === '.' || $entry === '..') {
                continue;
            }

            $path = $dir.'/'.$entry;

            if (is_dir($path)) {
                $this->removeDir($path);
            } else {
                unlink($path);
            }
        }

        rmdir($dir);
    }
}
