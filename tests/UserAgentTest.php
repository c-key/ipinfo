<?php

declare(strict_types=1);

namespace IpInfo\Tests;

use IpInfo\Domain\UserAgent;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class UserAgentTest extends TestCase
{
    private const string WINDOWS = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/143.0.0.0 Safari/537.36';
    private const string ANDROID = 'Mozilla/5.0 (Linux; Android 10; K) AppleWebKit/537.36 (KHTML, like Gecko)';

    #[DataProvider('texts')]
    public function testReadsTheHeader(string $text, ?string $browser, ?string $system, string $device): void
    {
        $agent = new UserAgent($text);
        $found = $agent->browser();
        self::assertSame($browser, $found === null ? null : "{$found['name']} {$found['version']}");
        self::assertSame($system, $agent->system());
        self::assertSame($device, $agent->device());
    }

    /** @return iterable<string, array{string, string|null, string|null, string}> */
    public static function texts(): iterable
    {
        yield 'Chrome' => [self::WINDOWS, 'Chrome 143.0.0.0', 'Windows', 'computer'];
        yield 'Edge' => [self::WINDOWS . ' Edg/143.0.0.0', 'Edge 143.0.0.0', 'Windows', 'computer'];
        yield 'Opera' => [self::WINDOWS . ' OPR/125.0.0.0', 'Opera 125.0.0.0', 'Windows', 'computer'];
        yield 'Android phone' => [self::ANDROID . ' Chrome/143.0.0.0 Mobile Safari/537.36', 'Chrome 143.0.0.0', 'Android', 'phone'];
        yield 'Android tablet' => [
            self::ANDROID . ' SamsungBrowser/28.0 Chrome/130.0.0.0 Safari/537.36', 'Samsung Internet 28.0', 'Android', 'tablet',
        ];
        yield 'Firefox' => ['Mozilla/5.0 (X11; Linux x86_64; rv:146.0) Gecko/20100101 Firefox/146.0', 'Firefox 146.0', 'Linux', 'computer'];
        yield 'iPhone' => [
            'Mozilla/5.0 (iPhone; CPU iPhone OS 18_6 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/26.0 Mobile/15E148 Safari/604.1',
            'Safari 26.0', 'iOS', 'phone',
        ];
        yield 'iPad' => ['Mozilla/5.0 (iPad; CPU OS 12_2 like Mac OS X) CriOS/143.0 Mobile/15E148 Safari/604.1', 'Chrome 143.0', 'iPadOS', 'tablet'];
        yield 'Mac' => [
            'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/26.0 Safari/605.1.15',
            'Safari 26.0', 'macOS', 'computer',
        ];
        yield 'Chromebook' => ['Mozilla/5.0 (X11; CrOS x86_64 14541.0.0) Chrome/143.0.0.0 Safari/537.36', 'Chrome 143.0.0.0', 'Chrome OS', 'computer'];
        yield 'bot' => ['Mozilla/5.0 (compatible; Googlebot/2.1; +http://www.google.com/bot.html)', null, null, 'bot'];
        yield 'phone brand that ends with bot' => ['Mozilla/5.0 (Linux; Android 13; CUBOT P80) Mobile', null, 'Android', 'phone'];
        yield 'curl' => ['curl/8.23.0', 'curl 8.23.0', null, 'other'];
        yield 'nothing' => ['', null, null, 'other'];
    }

    #[DataProvider('brands')]
    public function testPrefersClientHints(string $brands, string $name, string $version): void
    {
        self::assertSame(['name' => $name, 'version' => $version], new UserAgent(self::WINDOWS, $brands)->browser());
    }

    /** @return iterable<string, array{string, string, string}> */
    public static function brands(): iterable
    {
        yield 'Brave' => ['"Brave";v="143", "Chromium";v="143", "Not A(Brand";v="24"', 'Brave', '143'];
        yield 'Edge' => ['"Not_A Brand";v="8", "Chromium";v="143", "Microsoft Edge";v="142"', 'Edge', '142'];
        yield 'Chrome' => ['"Chromium";v="143", "Google Chrome";v="142", "Not;A=Brand";v="99"', 'Chrome', '142'];
        yield 'plain Chromium falls back' => ['"Chromium";v="143", "Not)A;Brand";v="99"', 'Chrome', '143.0.0.0'];
    }

    public function testPrefersThePlatformHint(): void
    {
        self::assertSame('Linux', new UserAgent(self::WINDOWS, '', '"Linux"')->system());
        self::assertSame('Windows', new UserAgent(self::WINDOWS, '', '"Unknown"')->system());
    }
}
