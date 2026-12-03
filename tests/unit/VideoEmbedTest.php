<?php

use App\Libraries\VideoEmbed;
use App\Validation\PankhRules;
use CodeIgniter\Test\CIUnitTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * @internal
 */
final class VideoEmbedTest extends CIUnitTestCase
{
    /**
     * @return array<string, array{string, string, string}>
     */
    public static function supportedLinks(): array
    {
        return [
            'youtube watch'       => ['https://www.youtube.com/watch?v=M7lc1UVf-VE', 'https://www.youtube.com/watch?v=M7lc1UVf-VE', 'https://www.youtube-nocookie.com/embed/M7lc1UVf-VE?rel=0'],
            'youtube extra query' => ['https://youtube.com/watch?v=M7lc1UVf-VE&t=42s&list=abc', 'https://www.youtube.com/watch?v=M7lc1UVf-VE', 'https://www.youtube-nocookie.com/embed/M7lc1UVf-VE?rel=0'],
            'youtube mobile http' => ['http://m.youtube.com/watch?v=M7lc1UVf-VE', 'https://www.youtube.com/watch?v=M7lc1UVf-VE', 'https://www.youtube-nocookie.com/embed/M7lc1UVf-VE?rel=0'],
            'youtube short link'  => ['https://youtu.be/M7lc1UVf-VE?si=xyz', 'https://www.youtube.com/watch?v=M7lc1UVf-VE', 'https://www.youtube-nocookie.com/embed/M7lc1UVf-VE?rel=0'],
            'youtube embed'       => ['https://www.youtube.com/embed/M7lc1UVf-VE', 'https://www.youtube.com/watch?v=M7lc1UVf-VE', 'https://www.youtube-nocookie.com/embed/M7lc1UVf-VE?rel=0'],
            'youtube shorts'      => ['https://www.youtube.com/shorts/M7lc1UVf-VE', 'https://www.youtube.com/watch?v=M7lc1UVf-VE', 'https://www.youtube-nocookie.com/embed/M7lc1UVf-VE?rel=0'],
            'youtube nocookie'    => ['https://www.youtube-nocookie.com/embed/M7lc1UVf-VE', 'https://www.youtube.com/watch?v=M7lc1UVf-VE', 'https://www.youtube-nocookie.com/embed/M7lc1UVf-VE?rel=0'],
            'vimeo'               => ['https://vimeo.com/76979871', 'https://vimeo.com/76979871', 'https://player.vimeo.com/video/76979871'],
            'vimeo unlisted'      => ['https://vimeo.com/76979871/abc123def4', 'https://vimeo.com/76979871/abc123def4', 'https://player.vimeo.com/video/76979871?h=abc123def4'],
            'vimeo player'        => ['https://player.vimeo.com/video/76979871?h=abc123def4&autoplay=1', 'https://vimeo.com/76979871/abc123def4', 'https://player.vimeo.com/video/76979871?h=abc123def4'],
            'vimeo channel'       => ['https://vimeo.com/channels/staffpicks/76979871', 'https://vimeo.com/76979871', 'https://player.vimeo.com/video/76979871'],
        ];
    }

    #[DataProvider('supportedLinks')]
    public function testSupportedLinksAreNormalized(string $input, string $canonical, string $embed): void
    {
        $parsed = VideoEmbed::parse($input);

        $this->assertNotNull($parsed);
        $this->assertSame($canonical, $parsed['url']);
        $this->assertSame($embed, $parsed['embedUrl']);
        $this->assertSame($canonical, VideoEmbed::normalize($canonical), 'Canonical links must round-trip');
    }

    /**
     * @return array<string, array{string}>
     */
    public static function rejectedInputs(): array
    {
        return [
            'iframe html'          => ['<iframe src="https://www.youtube.com/embed/M7lc1UVf-VE"></iframe>'],
            'script injection'     => ['https://www.youtube.com/watch?v=M7lc1UVf-VE"><script>alert(1)</script>'],
            'javascript scheme'    => ['javascript:alert(1)//youtube.com/watch?v=M7lc1UVf-VE'],
            'data scheme'          => ['data:text/html,<script>alert(1)</script>'],
            'lookalike host'       => ['https://youtube.com.evil.example/watch?v=M7lc1UVf-VE'],
            'host in path'         => ['https://evil.example/www.youtube.com/watch?v=M7lc1UVf-VE'],
            'credentials'          => ['https://user:pass@www.youtube.com/watch?v=M7lc1UVf-VE'],
            'custom port'          => ['https://www.youtube.com:8443/watch?v=M7lc1UVf-VE'],
            'short youtube id'     => ['https://www.youtube.com/watch?v=abc'],
            'youtube id with dots' => ['https://youtu.be/../../evil'],
            'youtube playlist'     => ['https://www.youtube.com/playlist?list=PL123'],
            'vimeo non numeric'    => ['https://vimeo.com/about'],
            'vimeo bad hash'       => ['https://vimeo.com/76979871/NOT-A-HASH'],
            'unsupported provider' => ['https://www.dailymotion.com/video/x7tgad0'],
            'protocol relative'    => ['//www.youtube.com/watch?v=M7lc1UVf-VE'],
            'whitespace inside'    => ['https://www.youtube.com/watch?v=M7lc1UVf-VE onload=alert(1)'],
            'empty'                => [''],
        ];
    }

    #[DataProvider('rejectedInputs')]
    public function testUnsafeOrUnsupportedInputIsRejected(string $input): void
    {
        $this->assertNull(VideoEmbed::parse($input));
    }

    public function testValidationRuleExplainsRejection(): void
    {
        $rules = new PankhRules();
        $error = null;

        $this->assertTrue($rules->supported_video_url(''));
        $this->assertTrue($rules->supported_video_url('https://youtu.be/M7lc1UVf-VE'));
        $this->assertFalse($rules->supported_video_url('<iframe src="x"></iframe>', $error));
        $this->assertStringContainsString('Embed codes are not accepted', (string) $error);
    }
}
