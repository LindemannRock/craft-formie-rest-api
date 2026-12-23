<?php
/**
 * LindemannRock Formie REST API
 *
 * @link      https://lindemannrock.com
 * @copyright Copyright (c) 2026 LindemannRock
 */

declare(strict_types=1);

namespace lindemannrock\formierestapi\tests\Integration;

use lindemannrock\formierestapi\tests\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Process\Process;

/**
 * Protects aggregate-gate ordering, CI delegation, Act cleanup, and temp cleanup.
 *
 * @since 3.10.2
 */
final class QualityGateOrchestrationTest extends TestCase
{
    private const CONSTITUENTS = [
        'php-diagnostics',
        'package-validation',
        'platform-compatibility',
        'composer-audit',
        'php-quality',
        'phpunit',
        'ci-contract',
    ];

    public function testAggregateDeclaresEveryOwnedConstituentExactlyOnce(): void
    {
        $result = $this->runProcess(['bash', 'scripts/quality-gate', '--list']);
        self::assertSame(0, $result->getExitCode(), $result->getErrorOutput());

        $rows = array_values(array_filter(explode("\n", trim($result->getOutput()))));
        $ids = [];
        $families = [];
        foreach ($rows as $row) {
            [$id, $family] = explode("\t", $row, 2);
            $ids[] = $id;
            $families[] = $family;
        }

        self::assertSame(self::CONSTITUENTS, $ids);
        self::assertCount(count($families), array_unique($families));

        $composer = json_decode(
            (string)file_get_contents($this->packageRoot() . '/composer.json'),
            true,
            flags: JSON_THROW_ON_ERROR,
        );
        self::assertSame([
            'Composer\\Config::disableProcessTimeout',
            'bash scripts/quality-gate',
        ], $composer['scripts']['quality-gate']);
        self::assertSame('bash scripts/run-tests --no-progress', $composer['scripts']['test']);
        self::assertSame('phpunit --colors=always', $composer['scripts']['test:direct']);
        self::assertSame(['@ci', '@test'], $composer['scripts']['ci:full']);
    }

    #[DataProvider('constituentProvider')]
    public function testEveryConstituentFailureStopsAndPropagatesExactStatus(string $failureId): void
    {
        [$probe, $log] = $this->createGateProbe();
        $result = $this->runProcess(
            ['bash', 'scripts/quality-gate', '--probe', $probe],
            [
                'FORMIE_REST_API_GATE_PROBE_LOG' => $log,
                'FORMIE_REST_API_GATE_FAIL_ID' => $failureId,
            ],
        );

        self::assertSame(71, $result->getExitCode(), $result->getErrorOutput());
        $ids = $this->probeIds($log);
        self::assertSame($failureId, end($ids));
        self::assertStringContainsString("{$failureId} failed with exit 71.", $result->getErrorOutput());
    }

    public static function constituentProvider(): array
    {
        return array_combine(self::CONSTITUENTS, array_map(
            static fn(string $id): array => [$id],
            self::CONSTITUENTS,
        ));
    }

    public function testCurrentWorkflowDelegatesOnlyToCanonicalGate(): void
    {
        $result = $this->runProcess(['bash', 'scripts/check-ci-workflow', '.github/workflows/ci.yml']);

        self::assertSame(0, $result->getExitCode(), $result->getErrorOutput());
    }

    public function testDecoyJobCannotSatisfyMissingCanonicalCallInQualityGatesJob(): void
    {
        $workflow = $this->createWorkflowFixture(<<<'YAML'
jobs:
  quality-gates:
    runs-on: ubuntu-latest
    container: node:24-bookworm
    steps:
      - uses: actions/checkout@v6
      - run: git config --global --add safe.directory "$GITHUB_WORKSPACE"
      - uses: ramsey/composer-install@v4
  decoy:
    runs-on: ubuntu-latest
    steps:
      - run: composer quality-gate
YAML);

        $result = $this->runProcess(['bash', 'scripts/check-ci-workflow', $workflow]);

        self::assertNotSame(0, $result->getExitCode());
        self::assertStringContainsString("must invoke 'composer quality-gate' exactly once", $result->getErrorOutput());
    }

    public function testWorkflowValidatorRejectsMissingQualityGatesJob(): void
    {
        $workflow = $this->createWorkflowFixture(<<<'YAML'
jobs:
  decoy:
    runs-on: ubuntu-latest
    steps:
      - run: composer quality-gate
YAML);

        $result = $this->runProcess(['bash', 'scripts/check-ci-workflow', $workflow]);

        self::assertNotSame(0, $result->getExitCode());
        self::assertStringContainsString('must define jobs.quality-gates exactly once', $result->getErrorOutput());
    }

    public function testWorkflowValidatorRejectsDuplicateQualityGatesJobs(): void
    {
        $workflow = $this->createWorkflowFixture(<<<'YAML'
jobs:
  quality-gates:
    runs-on: ubuntu-latest
    steps:
      - uses: actions/checkout@v6
      - uses: ramsey/composer-install@v4
      - run: composer quality-gate
  quality-gates:
    runs-on: ubuntu-latest
    steps:
      - uses: actions/checkout@v6
      - uses: ramsey/composer-install@v4
      - run: composer quality-gate
YAML);

        $result = $this->runProcess(['bash', 'scripts/check-ci-workflow', $workflow]);

        self::assertNotSame(0, $result->getExitCode());
        self::assertStringContainsString('must define jobs.quality-gates exactly once', $result->getErrorOutput());
    }

    public function testWorkflowValidatorRejectsDuplicateCanonicalCallsInQualityGatesJob(): void
    {
        $workflow = $this->createWorkflowFixture(<<<'YAML'
jobs:
  quality-gates:
    runs-on: ubuntu-latest
    steps:
      - uses: actions/checkout@v6
      - uses: ramsey/composer-install@v4
      - run: composer quality-gate
      - run: composer quality-gate
YAML);

        $result = $this->runProcess(['bash', 'scripts/check-ci-workflow', $workflow]);

        self::assertNotSame(0, $result->getExitCode());
        self::assertStringContainsString("must invoke 'composer quality-gate' exactly once", $result->getErrorOutput());
    }

    public function testMissingProbeExecutableFailsBeforeAnyConstituentRuns(): void
    {
        $result = $this->runProcess(['bash', 'scripts/quality-gate', '--probe', '/missing/formie-rest-api-probe']);

        self::assertSame(2, $result->getExitCode());
        self::assertStringContainsString('--probe requires an absolute executable path', $result->getErrorOutput());
    }

    public function testPhpunitRunnerIncludesDisposableLifecycleProof(): void
    {
        $runner = (string)file_get_contents($this->packageRoot() . '/scripts/run-tests');
        $fixture = (string)file_get_contents(
            $this->packageRoot() . '/tests/Support/DisposableCraftProject.php',
        );

        self::assertSame(1, substr_count($runner, 'tests/Fixtures/Project/run.php --lifecycle-probe'));
        self::assertStringContainsString('FORMIE_REST_API_FIXTURE_SOURCE_VENDOR_ROOT', $runner);
        self::assertStringContainsString('tests/Fixtures/Project/run.php "$@"', $runner);
        self::assertStringNotContainsString('composer test', $runner);
        self::assertStringContainsString("'web/cpresources'", $fixture);
    }

    public function testPublicTestRunnerInitializesWorkspaceVendorWithoutComposerRecursion(): void
    {
        $root = $this->createTrackedTempDirectory('formie-rest-api-test-runner');
        $bin = $root . '/bin';
        $phpLog = $root . '/php.log';
        $composerLog = $root . '/composer.log';
        mkdir($bin);
        file_put_contents($phpLog, '');
        file_put_contents($composerLog, '');
        file_put_contents($bin . '/php', <<<'SH'
#!/bin/sh
printf '%s|%s\n' "$FORMIE_REST_API_FIXTURE_SOURCE_VENDOR_ROOT" "$*" >> "$FORMIE_REST_API_RUNNER_PHP_LOG"
exit 0
SH);
        chmod($bin . '/php', 0700);
        file_put_contents($bin . '/composer', <<<'SH'
#!/bin/sh
printf '%s\n' "$*" >> "$FORMIE_REST_API_RUNNER_COMPOSER_LOG"
exit 86
SH);
        chmod($bin . '/composer', 0700);

        $package = $root . '/plugins/formie-rest-api';
        mkdir($package . '/scripts', 0700, true);
        mkdir($root . '/vendor');
        touch($root . '/bootstrap.php');
        touch($root . '/vendor/autoload.php');
        copy($this->packageRoot() . '/scripts/run-tests', $package . '/scripts/run-tests');

        $process = new Process(
            ['/bin/bash', 'scripts/run-tests', '--no-progress'],
            $package,
            [
                'BASH_ENV' => '',
                'PATH' => $bin . ':/usr/bin:/bin',
                'FORMIE_REST_API_RUNNER_PHP_LOG' => $phpLog,
                'FORMIE_REST_API_RUNNER_COMPOSER_LOG' => $composerLog,
            ],
        );
        $process->run();

        $vendorRoot = $root . '/vendor';
        self::assertSame(0, $process->getExitCode(), $process->getErrorOutput());
        self::assertSame([
            $vendorRoot . '|tests/Fixtures/Project/run.php --no-progress',
            $vendorRoot . '|tests/Fixtures/Project/run.php --lifecycle-probe',
        ], array_values(array_filter(explode("\n", trim((string)file_get_contents($phpLog))))));
        self::assertSame('', (string)file_get_contents($composerLog));
    }

    public function testWorkflowValidatorRejectsPartialDuplicateCommands(): void
    {
        $root = $this->createTrackedTempDirectory('formie-rest-api-workflow');
        $workflow = $root . '/ci.yml';
        file_put_contents($workflow, <<<'YAML'
jobs:
  quality-gates:
    runs-on: ubuntu-latest
    steps:
      - uses: actions/checkout@v6
      - uses: ramsey/composer-install@v4
      - run: composer phpstan
      - run: composer quality-gate
YAML);

        $result = $this->runProcess(['bash', 'scripts/check-ci-workflow', $workflow]);

        self::assertNotSame(0, $result->getExitCode());
        self::assertStringContainsString('without partial duplicate constituents', $result->getErrorOutput());
    }

    public function testActFailurePropagatesAndRequestsRunnerCleanup(): void
    {
        $root = $this->createTrackedTempDirectory('formie-rest-api-act');
        $bin = $root . '/bin';
        $resources = $root . '/resources';
        mkdir($bin);
        mkdir($resources);
        mkdir($root . '/scripts');
        mkdir($root . '/.github/workflows', recursive: true);
        copy($this->packageRoot() . '/scripts/act-quality-gates', $root . '/scripts/act-quality-gates');
        copy($this->packageRoot() . '/scripts/check-ci-workflow', $root . '/scripts/check-ci-workflow');
        copy($this->packageRoot() . '/.github/workflows/ci.yml', $root . '/.github/workflows/ci.yml');
        $argumentLog = $root . '/act-arguments.log';
        $fakeAct = $bin . '/act';
        file_put_contents($fakeAct, <<<'SH'
#!/bin/sh
printf '%s\n' "$*" > "$FORMIE_REST_API_ACT_ARGUMENT_LOG"
touch "$FORMIE_REST_API_ACT_RESOURCE_ROOT/job-container"
touch "$FORMIE_REST_API_ACT_RESOURCE_ROOT/service-container"
case " $* " in
    *" --rm "*) rm -f "$FORMIE_REST_API_ACT_RESOURCE_ROOT"/* ;;
esac
exit 73
SH);
        chmod($fakeAct, 0700);

        $process = new Process(
            ['/bin/bash', 'scripts/act-quality-gates'],
            $root,
            [
                'BASH_ENV' => '',
                'PATH' => $bin . ':/usr/bin:/bin',
                'FORMIE_REST_API_ACT_ARGUMENT_LOG' => $argumentLog,
                'FORMIE_REST_API_ACT_RESOURCE_ROOT' => $resources,
            ],
        );
        $process->run();

        self::assertSame(73, $process->getExitCode(), $process->getErrorOutput());
        self::assertStringContainsString('--rm', (string)file_get_contents($argumentLog));
        self::assertSame([], array_values(array_diff(scandir($resources) ?: [], ['.', '..'])));
    }

    public function testAuditTempCleansAfterInjectedFailure(): void
    {
        $root = $this->createTrackedTempDirectory('formie-rest-api-runner-cleanup');
        $bin = $root . '/bin';
        mkdir($bin);
        $fakeComposer = $bin . '/composer';
        file_put_contents($fakeComposer, <<<'SH'
#!/bin/sh
printf '%s\n' "$1" >> "$TMPDIR/composer-calls"
SH);
        chmod($fakeComposer, 0700);

        $audit = $this->runProcess(
            ['bash', 'scripts/composer-audit'],
            [
                'BASH_ENV' => '',
                'PATH' => $bin . ':/usr/bin:/bin',
                'TMPDIR' => $root,
                'FORMIE_REST_API_COMPOSER_AUDIT_FORCE_TEMP' => '1',
                'FORMIE_REST_API_COMPOSER_AUDIT_FAIL_STAGE' => 'after-update',
            ],
        );
        self::assertSame(79, $audit->getExitCode(), $audit->getErrorOutput());
        self::assertSame("update\n", file_get_contents($root . '/composer-calls'));
        self::assertSame([], glob($root . '/formie-rest-api-composer-audit.*') ?: []);
    }

    public function testComposerAuditResolutionDefersToOneExplicitAudit(): void
    {
        $script = (string)file_get_contents($this->packageRoot() . '/scripts/composer-audit');

        self::assertStringContainsString('composer update --no-install --no-scripts --no-audit', $script);
        self::assertSame(1, substr_count($script, 'composer audit --abandoned=report --locked'));
    }

    /** @return array{string, string} */
    private function createGateProbe(): array
    {
        $root = $this->createTrackedTempDirectory('formie-rest-api-gate-probe');
        $probe = $root . '/probe.sh';
        $log = $root . '/constituents.log';
        file_put_contents($probe, <<<'SH'
#!/bin/sh
printf '%s:%s\n' "$1" "$2" >> "$FORMIE_REST_API_GATE_PROBE_LOG"
if [ "$1" = "${FORMIE_REST_API_GATE_FAIL_ID:-}" ]; then exit 71; fi
exit 0
SH);
        chmod($probe, 0700);
        file_put_contents($log, '');

        return [$probe, $log];
    }

    /** @return list<string> */
    private function probeIds(string $path): array
    {
        $lines = array_values(array_filter(explode("\n", trim((string)file_get_contents($path)))));

        return array_map(static fn(string $line): string => explode(':', $line, 2)[0], $lines);
    }

    private function createWorkflowFixture(string $contents): string
    {
        $root = $this->createTrackedTempDirectory('formie-rest-api-workflow');
        $workflow = $root . '/ci.yml';
        file_put_contents($workflow, $contents);

        return $workflow;
    }

    private function runProcess(array $command, array $environment = []): Process
    {
        $process = new Process($command, $this->packageRoot(), $environment);
        $process->setTimeout(60);
        $process->run();

        return $process;
    }

    private function packageRoot(): string
    {
        return dirname(__DIR__, 2);
    }
}
