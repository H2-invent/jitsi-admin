<?php
declare(strict_types=1);

namespace App\Tests\Service\Transcription;

use App\Entity\Server;
use App\Service\Transcription\Provider\Mistral\MistralVoxtralMiniProvider;
use App\Service\Transcription\Provider\Mistral\VoxtralMiniMediaConverter;
use App\Service\Transcription\Provider\Mistral\VoxtralMiniTranscriber;
use App\Service\Transcription\Provider\OpenAI\OpenAIWhisperProvider;
use App\Service\Transcription\Provider\OpenAI\WhisperMediaConverter;
use App\Service\Transcription\Provider\OpenAI\WhisperTranscriber;
use App\Service\Transcription\TranscriptionProvider;
use App\Service\Transcription\TranscriptionProviderResolver;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\TestCase;
use RuntimeException;

#[AllowMockObjectsWithoutExpectations]
class TranscriptionProviderResolverTest extends TestCase
{
    private TranscriptionProviderResolver $resolver;
    private OpenAIWhisperProvider $whisperProvider;
    private MistralVoxtralMiniProvider $voxtralMiniProvider;

    protected function setUp(): void
    {
        // The resolver only ever returns the provider instances it was constructed with, so the
        // converter/transcriber collaborators are mocked: building the real ones would add nothing.
        $this->whisperProvider = new OpenAIWhisperProvider(
            $this->createMock(WhisperMediaConverter::class),
            $this->createMock(WhisperTranscriber::class),
        );
        $this->voxtralMiniProvider = new MistralVoxtralMiniProvider(
            $this->createMock(VoxtralMiniMediaConverter::class),
            $this->createMock(VoxtralMiniTranscriber::class),
        );

        $this->resolver = new TranscriptionProviderResolver($this->whisperProvider, $this->voxtralMiniProvider);
    }

    public function testResolveReturnsWhisperProvider(): void
    {
        $server = (new Server())->setTranscriptionProvider(TranscriptionProvider::OPEN_AI_WHISPER);

        $this->assertSame($this->whisperProvider, $this->resolver->resolve($server));
    }

    public function testResolveReturnsVoxtralMiniProvider(): void
    {
        $server = (new Server())->setTranscriptionProvider(TranscriptionProvider::MISTRAL_VOXTRAL_MINI);

        $this->assertSame($this->voxtralMiniProvider, $this->resolver->resolve($server));
    }

    public function testResolveThrowsForUnsupportedProvider(): void
    {
        $server = (new Server())->setTranscriptionProvider(null);

        $this->expectException(RuntimeException::class);

        $this->resolver->resolve($server);
    }
}
