<?php
declare(strict_types=1);

namespace App\Tests\Service\Transcription\Provider;

use App\Service\Transcription\Provider\OpenAI\WhisperMediaConverter;
use FFMpeg\Driver\FFMpegDriver;
use FFMpeg\FFMpeg;
use FFMpeg\FFProbe;
use FFMpeg\Format\Audio\DefaultAudio;
use FFMpeg\Media\Video;
use Gaufrette\File;
use Gaufrette\FilesystemInterface;
use Generator;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\TestCase;
use RuntimeException;

#[AllowMockObjectsWithoutExpectations]
class AbstractMediaConverterTest extends TestCase
{
    public function testConvertRecordingToMp3ThrowsWhenRecordingMissing(): void
    {
        $filesystem = $this->createMock(FilesystemInterface::class);
        $filesystem->method('has')->with('missing.mp4')->willReturn(false);

        $converter = new WhisperMediaConverter($this->createMock(FFMpeg::class), $filesystem);

        $this->expectException(RuntimeException::class);

        $this->invokeProtected($converter, 'convertRecordingToMp3', ['missing.mp4']);
    }

    public function testConvertRecordingToMp3EncodesRecordingAndRemovesTempVideo(): void
    {
        $file = $this->createMock(File::class);
        $file->method('getContent')->willReturn('raw-video-bytes');

        $filesystem = $this->createMock(FilesystemInterface::class);
        $filesystem->method('has')->with('recording.mp4')->willReturn(true);
        $filesystem->method('get')->with('recording.mp4')->willReturn($file);

        $capturedVideoPath = null;
        $capturedVideoContent = null;
        $savedFormat = null;
        $savedAudioPath = null;

        $video = $this->getMockBuilder(Video::class)
            ->setConstructorArgs(['/tmp/unused.mp4', $this->createMock(FFMpegDriver::class), $this->createMock(FFProbe::class)])
            ->onlyMethods(['save'])
            ->getMock();
        $video->method('save')->willReturnCallback(
            function ($format, string $path) use (&$savedFormat, &$savedAudioPath, $video) {
                $savedFormat = $format;
                $savedAudioPath = $path;
                file_put_contents($path, 'encoded-audio');
                return $video;
            }
        );

        $ffmpeg = $this->createMock(FFMpeg::class);
        $ffmpeg->method('open')->willReturnCallback(
            function (string $path) use (&$capturedVideoPath, &$capturedVideoContent, $video) {
                $capturedVideoPath = $path;
                $capturedVideoContent = file_get_contents($path);
                return $video;
            }
        );

        $converter = new WhisperMediaConverter($ffmpeg, $filesystem);

        try {
            $audioPath = $this->invokeProtected($converter, 'convertRecordingToMp3', ['recording.mp4']);

            $this->assertSame('raw-video-bytes', $capturedVideoContent);
            $this->assertNotNull($capturedVideoPath);
            $this->assertStringEndsWith('.mp4', $capturedVideoPath);
            $this->assertFileDoesNotExist($capturedVideoPath);

            $this->assertSame($audioPath, $savedAudioPath);
            $this->assertStringEndsWith('.mp3', $audioPath);
            $this->assertFileExists($audioPath);
            $this->assertSame('encoded-audio', file_get_contents($audioPath));
            $this->assertInstanceOf(DefaultAudio::class, $savedFormat);
        } finally {
            if ($savedAudioPath !== null && file_exists($savedAudioPath)) {
                unlink($savedAudioPath);
            }
        }
    }

    public function testYieldChunksOfRecordingConvertsThenDelegatesToSplit(): void
    {
        // AbstractMediaConverter cannot be instantiated on its own, so a concrete provider supplies the
        // two abstract methods; only the two methods this test drives are stubbed, the rest stays real.
        $converter = $this->getMockBuilder(WhisperMediaConverter::class)
            ->setConstructorArgs([$this->createMock(FFMpeg::class), $this->createMock(FilesystemInterface::class)])
            ->onlyMethods(['convertRecordingToMp3', 'splitAudioIntoChunks'])
            ->getMock();
        $converter->method('convertRecordingToMp3')->willReturn('/converted/recording.mp4.mp3');
        $converter->expects($this->once())
            ->method('splitAudioIntoChunks')
            ->with('/converted/recording.mp4.mp3')
            ->willReturnCallback(
                static function (): Generator {
                    yield 'chunk-a';
                    yield 'chunk-b';
                }
            );

        $chunks = iterator_to_array($converter->yieldChunksOfRecording('recording.mp4'));

        $this->assertSame(['chunk-a', 'chunk-b'], $chunks);
    }

    public function testDeleteChunksRemovesExistingFilesAndIgnoresMissingOnes(): void
    {
        $converter = new WhisperMediaConverter(
            $this->createMock(FFMpeg::class),
            $this->createMock(FilesystemInterface::class),
        );

        $first = tempnam(sys_get_temp_dir(), 'chunk_first_');
        $second = tempnam(sys_get_temp_dir(), 'chunk_second_');
        file_put_contents($first, 'a');
        file_put_contents($second, 'b');

        $converter->deleteChunks([$first, $second, '/definitely/not/here-' . uniqid() . '.mp3']);

        $this->assertFileDoesNotExist($first);
        $this->assertFileDoesNotExist($second);
    }

    private function invokeProtected(object $object, string $method, array $arguments = []): mixed
    {
        // setAccessible() has been a no-op since PHP 8.1 and is deprecated in 8.5, so invoke directly.
        return (new \ReflectionMethod($object, $method))->invokeArgs($object, $arguments);
    }
}
