<?php

declare(strict_types=1);

namespace IpInfo\Domain;

/**
 * A rough guess from what the browser says about itself. Client hints are preferred because Brave and others
 * hide behind the name Chrome in the User-Agent header. Only Chromium browsers send them, and only with HTTPS.
 */
final readonly class UserAgent
{
    /** The order matters: Edge and Opera also call themselves Chrome, and Chrome calls itself Safari. */
    private const array BROWSERS = [
        'Edge' => '~\bEdg(?:e|A|iOS)?/([\d.]+)~',
        'Opera' => '~\bOPR/([\d.]+)~',
        'Samsung Internet' => '~\bSamsungBrowser/([\d.]+)~',
        'Firefox' => '~\b(?:Firefox|FxiOS)/([\d.]+)~',
        'Chrome' => '~\b(?:Chrome|CriOS)/([\d.]+)~',
        'Safari' => '~\bVersion/([\d.]+).*\bSafari/~',
        'curl' => '~^curl/([\d.]+)~',
        'Wget' => '~^Wget/([\d.]+)~',
    ];

    private const array SYSTEMS = [
        'iOS' => '~\b(?:iPhone|iPod)\b~',
        'iPadOS' => '~\biPad\b~',
        'Android' => '~\bAndroid\b~',
        'Windows' => '~\bWindows\b~',
        'Chrome OS' => '~\bCrOS\b~',
        'macOS' => '~\bMacintosh\b~',
        'Linux' => '~\bLinux\b~',
    ];

    /** An iPad usually claims to be a Mac and counts as a computer then. */
    private const array DEVICES = [
        'bot' => '~(?<!cu)bot|crawl|spider~i',
        'tablet' => '~iPad|Tablet|Android(?!.*Mobile)~i',
        'phone' => '~iPhone|Android|Mobile~i',
        'computer' => '~Windows|Macintosh|Linux|CrOS~i',
    ];

    /** @param string $brands the header Sec-CH-UA, for example "Chromium";v="143", "Brave";v="143" */
    public function __construct(private string $text, private string $brands = '', private string $platform = '')
    {
    }

    /** @return array{name: string, version: string}|null */
    public function browser(): ?array
    {
        $brands = [];
        preg_match_all('/"([^"]*)";\s*v="([^"]*)"/', $this->brands, $brands, PREG_SET_ORDER);
        foreach ($brands as [, $name, $version]) {
            // Browsers add an invented brand such as "Not_A Brand", so that servers do not rely on fixed lists.
            if ($name !== 'Chromium' && preg_match('/Not.?A.?Brand/i', $name) !== 1) {
                return ['name' => (string) preg_replace('/^(?:Google|Microsoft) /', '', $name), 'version' => $version];
            }
        }
        foreach (self::BROWSERS as $name => $pattern) {
            $match = [];
            if (preg_match($pattern, $this->text, $match) === 1) {
                return ['name' => $name, 'version' => $match[1]];
            }
        }
        return null;
    }

    /** Without a version, because browsers report outdated ones on purpose: Windows 11 appears as Windows 10. */
    public function system(): ?string
    {
        $platform = trim($this->platform, '"');
        return $platform !== '' && $platform !== 'Unknown' ? $platform : self::first(self::SYSTEMS, $this->text);
    }

    public function device(): string
    {
        return self::first(self::DEVICES, $this->text) ?? 'other';
    }

    /** @param array<string, string> $patterns */
    private static function first(array $patterns, string $text): ?string
    {
        return array_find_key($patterns, static fn (string $pattern): bool => preg_match($pattern, $text) === 1);
    }
}
