<?php
declare(strict_types=1);

namespace App\Tests\Service\Transcription\Provider;

use App\Entity\Server;
use App\Service\Transcription\Provider\AbstractTranscriber;
use Generator;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

#[AllowMockObjectsWithoutExpectations]
class AbstractTranscriberTest extends TestCase
{
    public function testTranscribeAudioChunksCreatesClientOnceAndFormatsSentences(): void
    {
        $server = new Server();
        $client = new \stdClass();
        $seen = [];

        $transcriber = $this->transcriber();
        $transcriber->expects($this->once())->method('createClient')->with($server)->willReturn($client);
        $transcriber->method('transcribeChunk')->willReturnCallback(
            static function (string $chunkPath, mixed $usedClient) use (&$seen): string {
                $seen[] = [$chunkPath, $usedClient];

                return match ($chunkPath) {
                    'a.mp3' => 'Hello world. ',
                    'b.mp3' => 'How are you? ',
                    'c.mp3' => ' Fine!',
                    default => '',
                };
            }
        );

        [$text, $chunks] = $transcriber->transcribeAudioChunks(
            $this->generator(['a.mp3', 'b.mp3', 'c.mp3']),
            $server,
        );

        $this->assertSame("Hello world.\nHow are you?\nFine!", $text);
        $this->assertSame(['a.mp3', 'b.mp3', 'c.mp3'], $chunks);
        $this->assertSame([['a.mp3', $client], ['b.mp3', $client], ['c.mp3', $client]], $seen);
    }

    public function testTranscribeAudioChunksWithNoChunksReturnsEmptyResult(): void
    {
        $server = new Server();

        $transcriber = $this->transcriber();
        $transcriber->expects($this->once())->method('createClient')->with($server);
        $transcriber->expects($this->never())->method('transcribeChunk');

        [$text, $chunks] = $transcriber->transcribeAudioChunks($this->generator([]), $server);

        $this->assertSame('', $text);
        $this->assertSame([], $chunks);
    }

    public function testProcessChunksJoinsWithSingleSpacesAndKeepsChunkList(): void
    {
        $calls = [];

        [$text, $chunks] = $this->invokeProtected(
            $this->transcriber(),
            'processChunks',
            [
                $this->generator(['x', 'y', 'z']),
                function (string $chunk) use (&$calls): string {
                    $calls[] = $chunk;
                    return 'T' . $chunk;
                },
            ],
        );

        $this->assertSame(['x', 'y', 'z'], $calls);
        $this->assertSame('Tx Ty Tz', $text);
        $this->assertSame(['x', 'y', 'z'], $chunks);
    }

    public function testProcessChunksWithEmptyGeneratorReturnsEmptyResult(): void
    {
        [$text, $chunks] = $this->invokeProtected(
            $this->transcriber(),
            'processChunks',
            [
                $this->generator([]),
                fn(string $chunk): string => $chunk,
            ],
        );

        $this->assertSame('', $text);
        $this->assertSame([], $chunks);
    }

    /**
     * @dataProvider formatAsSentencesProvider
     */
    #[DataProvider('formatAsSentencesProvider')]
    public function testFormatAsSentences(string $input, string $expected): void
    {
        $this->assertSame($expected, $this->invokeProtected($this->transcriber(), 'formatAsSentences', [$input]));
    }

    public static function formatAsSentencesProvider(): array
    {
        return [
            'multiple sentence endings' => ['One. Two! Three?', "One.\nTwo!\nThree?"],
            'no punctuation' => ['SingleSentence', 'SingleSentence'],
            'empty string' => ['', ''],
            'only whitespace' => ['   ', ''],
            'trailing whitespace trimmed' => ['Trailing space.   ', 'Trailing space.'],
            'newlines between sentences' => ["A.\n\nB.", "A.\nB."],
            'comma does not split' => ['a, b, c.', 'a, b, c.'],
        ];
    }

    /**
     * AbstractTranscriber's two abstract methods are doubled; every concrete method stays the real one.
     */
    private function transcriber(): AbstractTranscriber&MockObject
    {
        return $this->getMockBuilder(AbstractTranscriber::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['createClient', 'transcribeChunk'])
            ->getMock();
    }

    private function generator(array $items): Generator
    {
        foreach ($items as $item) {
            yield $item;
        }
    }

    private function invokeProtected(object $object, string $method, array $arguments = []): mixed
    {
        // setAccessible() has been a no-op since PHP 8.1 and is deprecated in 8.5, so invoke directly.
        return (new \ReflectionMethod($object, $method))->invokeArgs($object, $arguments);
    }
}
