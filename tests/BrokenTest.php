<?php

declare(strict_types=1);

namespace Specrig\Tests;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class BrokenTest extends TestCase
{
    private const RUN = <<<'PHP'
        <?php
        require $argv[1];
        chdir($argv[2]);
        Specrig\Behat\Broken::install();
        mkdir('made/deep', recursive: true);
        file_put_contents('made/a.txt', 'one', LOCK_EX);
        file_put_contents('made/a.txt', ' two', FILE_APPEND);
        rename('made/a.txt', 'made/b.txt');
        touch('made/b.txt', 1000);
        clearstatcache();
        $kept = [file_get_contents('made/b.txt'), filemtime('made/b.txt'), scandir('made'), is_file('made/a.txt'), file_get_contents('app/late.php')];
        unlink('made/b.txt');
        rmdir('made/deep');
        rmdir('made');
        echo json_encode([...$kept, is_dir('made'), include 'app/late.php']);
        PHP;

    #[DataProvider('texts')]
    public function testAFileIsIncludedWithTheTextGivenUnderItsOwnName(?string $text, mixed $included, bool $taken): void
    {
        $dir = (string) realpath(Temp::dir());
        $source = "<?php\n\nreturn ['no', __FILE__, __LINE__];\n";
        mkdir("{$dir}/service/app", recursive: true);
        mkdir("{$dir}/break");
        file_put_contents("{$dir}/service/app/late.php", $source);
        file_put_contents("{$dir}/run.php", self::RUN);
        $replace = [];
        if ($text !== null) {
            file_put_contents("{$dir}/break/late.php", $text);
            $replace["{$dir}/service/app/late.php"] = "{$dir}/break/late.php";
        }
        file_put_contents("{$dir}/break/overlay.json", json_encode(['Replace' => (object) $replace]));

        $process = proc_open(
            [PHP_BINARY, "{$dir}/run.php", dirname(__DIR__) . '/vendor/autoload.php', "{$dir}/service"],
            [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes,
            env_vars: ['SPECRIG_BREAK' => "{$dir}/break"] + getenv(),
        );
        $out = (string) stream_get_contents($pipes[1]);
        proc_close($process);

        $got = json_decode($out, true);
        if ($included === null) {
            $this->assertNull($got, $out);
        } else {
            $included[1] = "{$dir}/service/app/late.php";
            $this->assertSame(['one two', 1000, ['.', '..', 'b.txt', 'deep'], false, $source, false, $included], $got, $out);
        }
        $this->assertSame($taken, is_file("{$dir}/break/taken"));
        $this->assertSame($source, file_get_contents("{$dir}/service/app/late.php"));
    }

    public static function texts(): iterable
    {
        yield 'broken' => ["<?php\n\nreturn ['yes', __FILE__, __LINE__];\n", ['yes', '', 3], true];
        yield 'no PHP' => ["<?php\n\nreturn ['yes', ;\n", null, false];
        yield 'nothing broken' => [null, ['no', '', 3], true];
    }
}
