<?php

declare(strict_types=1);

namespace Survos\Slugline\Tests;

use PHPUnit\Framework\TestCase;
use Survos\Slugline\Catalog;
use Survos\Slugline\Parser;
use Survos\Slugline\Script;
use Survos\Slugline\Voice\DirectoryTakes;
use Survos\Slugline\Voice\DraftCache;
use Survos\Slugline\Voice\Recording;
use Survos\Slugline\Voice\Synthesizer;
use Survos\Slugline\Voice\Timing;
use Survos\Slugline\Voice\Voicer;
use Survos\Slugline\Voice\VoiceStudio;
use Survos\Slugline\Voice\Wav;

final class VoiceTest extends TestCase
{
    private const string SCRIPT = __DIR__.'/fixtures/desmoines/iowa-state-capitol.fountain';
    private string $dir;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir().'/slugline-voice-'.bin2hex(random_bytes(4));
        mkdir($this->dir);
    }

    protected function tearDown(): void
    {
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($this->dir, \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::CHILD_FIRST) as $file) {
            $file->isDir() ? rmdir($file->getPathname()) : unlink($file->getPathname());
        }
        rmdir($this->dir);
    }

    public function testDraftVoicesEachLineOnceAndCachesIt(): void
    {
        [$script, $catalog] = $this->capitol();
        $tts = $this->fakeTts();
        $voicer = new Voicer($tts, new DraftCache($this->dir.'/draft'));

        $voicing = $voicer->voice($script, $catalog);
        self::assertSame([], $voicing->missing);
        self::assertCount(13, $voicing->recordings);
        self::assertSame(13, $voicing->synthesized);

        $stone = $voicing->get('06c');
        self::assertSame('STONE', $stone?->speaker);
        self::assertSame('stone', $stone->voice);
        self::assertSame(Recording::DRAFT, $stone->mode);
        self::assertSame(['engine' => 'mlx-audio', 'voice' => 'am_michael'], $tts->calls[array_search($stone->text, array_column($tts->calls, 'text'), true)]['preset']);
        // The voice speaks spoken=, not the caption.
        self::assertStringStartsWith('By eighteen sixty-eight', (string) $voicing->get('06b')?->text);
        self::assertEqualsWithDelta(mb_strlen((string) $stone->text) * 0.05, $stone->seconds, 0.01);

        $again = $voicer->voice($script, $catalog);
        self::assertSame(0, $again->synthesized, 'Unchanged lines come from the cache.');
        self::assertSame($voicing->get('06c')?->path, $again->get('06c')?->path);

        $edited = (new Parser())->parse(str_replace('Today Iowa\'s governors live at Terrace Hill.[[id=06d spoken="He also asked for a governor\'s residence. Today, Iowa\'s governors live at Terrace Hill."]]', 'Iowa\'s governors live at Terrace Hill now.[[id=06d]]', (string) file_get_contents(self::SCRIPT)));
        self::assertSame(1, $voicer->voice($edited, $catalog)->synthesized, 'Only the changed line is voiced again.');
    }

    public function testTimingComesFromTheAudioInUse(): void
    {
        [$script, $catalog] = $this->capitol();
        $voicing = (new Voicer($this->fakeTts(), new DraftCache($this->dir.'/draft')))->voice($script, $catalog);
        $timing = (new Timing(gap: 0.35))->scene($script->scenes[5], $voicing);

        self::assertSame(['06b', '06c', '06d'], array_column($timing['parts'], 'line'));
        self::assertSame(['NARRATOR', 'STONE', 'NARRATOR'], array_column($timing['parts'], 'speaker'));
        $b = $voicing->get('06b')?->seconds;
        self::assertEqualsWithDelta($b + 0.35, $timing['parts'][1]['start'], 0.011);
        self::assertSame($timing['parts'][2]['end'], $timing['seconds']);

        // The clipping's quote is highlighted while the narrator reads it: an estimate without word times.
        self::assertCount(1, $timing['cues']);
        $cue = $timing['cues'][0];
        self::assertSame('06b', $cue['line']);
        self::assertTrue($cue['estimated']);
        self::assertGreaterThan(0, $cue['start']);
        self::assertLessThan($timing['parts'][0]['end'], $cue['end']);

        self::assertStringNotContainsString((string) $timing['seconds'], (string) file_get_contents(self::SCRIPT), 'Timings never go into the script.');
    }

    public function testFinalUsesApprovedTakesByLineId(): void
    {
        [$script, $catalog] = $this->capitol();
        mkdir($this->dir.'/takes');
        file_put_contents($this->dir.'/takes/06c.wav', Wav::silence(7.08));
        file_put_contents($this->dir.'/takes/06b.mp3', 'ID3');
        file_put_contents($this->dir.'/takes/06b.json', '{"seconds": 15.65}');

        $voicing = (new Voicer(takes: new DirectoryTakes($this->dir.'/takes')))->voice($script, $catalog, Recording::FINAL);

        self::assertSame(7.08, $voicing->get('06c')?->seconds);
        self::assertSame(Recording::FINAL, $voicing->get('06c')->mode);
        self::assertSame(15.65, $voicing->get('06b')?->seconds);
        self::assertContains('01b: no approved take.', $voicing->missing);
    }

    public function testVoiceStudioSendsThePresetAsAForm(): void
    {
        $sent = [];
        $studio = new VoiceStudio('http://127.0.0.1:3900/', static function (string $url, array $fields) use (&$sent): string {
            $sent = [$url, $fields];

            return Wav::silence(1.0);
        });

        self::assertSame(1.0, Wav::seconds($studio->synthesize('Hello.', ['engine' => 'mlx-audio', 'voice' => 'af_heart', 'speed' => 0.92])));
        self::assertSame(['http://127.0.0.1:3900/generate', ['text' => 'Hello.', 'engine' => 'mlx-audio', 'preset_voice' => 'af_heart', 'speed' => '0.92']], $sent);
    }

    /** @return array{Script, Catalog} */
    private function capitol(): array
    {
        $script = (new Parser())->parseFile(self::SCRIPT);

        return [$script, Catalog::forScript(self::SCRIPT, $script) ?? throw new \LogicException('No catalog.')];
    }

    /** A synthesizer that answers silence, 50 ms per character, and records what it was asked. */
    private function fakeTts(): Synthesizer
    {
        return new class implements Synthesizer {
            /** @var list<array{text: string, preset: array<string, mixed>}> */
            public array $calls = [];

            public function synthesize(string $text, array $preset): string
            {
                $this->calls[] = ['text' => $text, 'preset' => $preset];

                return Wav::silence(mb_strlen($text) * 0.05, 8000);
            }
        };
    }
}
