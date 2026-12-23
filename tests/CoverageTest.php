<?php

declare(strict_types=1);

namespace Specrig\Tests;

use PHPUnit\Framework\TestCase;
use Specrig\Behat\Coverage;

final class CoverageTest extends TestCase
{
    protected function tearDown(): void
    {
        putenv('SPECRIG_COVERAGE');
    }

    public function testNothingIsRecordedUnasked(): void
    {
        $this->assertNull(Coverage::start($this->service()));
    }

    public function testARunRecordsWhatItReachedOfTheServicesOwnCode(): void
    {
        $this->requirePcov();
        if ((string) ini_get('pcov.directory') === '') {
            $this->markTestSkipped('pcov.directory is not set');
        }
        $service = $this->service();
        putenv("SPECRIG_COVERAGE={$service}/cover.xml");

        $coverage = Coverage::start($service);
        (require "{$service}/routes/api.php")(1);
        $coverage->write();

        $report = simplexml_load_file("{$service}/cover.xml");
        $hits = [];
        foreach ($report->xpath('//class') as $class) {
            foreach ($class->lines->line as $line) {
                $hits[basename((string) $class['filename'])][(int) $line['number']] = (int) $line['hits'];
            }
        }
        $this->assertSame(['api.php'], array_keys($hits));
        $this->assertSame([5 => 0, 7 => 1], array_intersect_key($hits['api.php'], [5 => 0, 7 => 0]));
    }

    public function testPcovLeftToItselfIsRefused(): void
    {
        $this->requirePcov();
        if ((string) ini_get('pcov.directory') !== '') {
            $this->markTestSkipped('pcov.directory is set');
        }
        $service = $this->service();
        putenv("SPECRIG_COVERAGE={$service}/cover.xml");

        $this->expectExceptionMessage('pcov.directory');
        Coverage::start($service);
    }

    private function requirePcov(): void
    {
        if (!extension_loaded('pcov')) {
            $this->markTestSkipped('needs the pcov extension');
        }
    }

    private function service(): string
    {
        $dir = Temp::dir();
        foreach ([
            'composer.json' => '{"require": {"laravel/framework": "^13.0"}}',
            'routes/api.php' => "<?php\n\nreturn function (int \$id) {\n    if (\$id === 0) {\n        return 'none';\n    }\n    return 'one';\n};\n",
            'tests/steps/Steps.php' => "<?php\n\nreturn 1;\n",
        ] as $file => $text) {
            @mkdir(dirname("{$dir}/{$file}"), 0777, true);
            file_put_contents("{$dir}/{$file}", $text);
        }
        return $dir;
    }
}
