<?php

declare(strict_types=1);

namespace IpInfo\Tests;

use IpInfo\Presentation\HeaderTree;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class HeaderTreeTest extends TestCase
{
    /** @param array<array-key, string> $headers */
    #[DataProvider('trees')]
    public function testBuildsTheTree(array $headers, string $expected): void
    {
        self::assertSame($expected, json_encode((object) HeaderTree::build($headers), JSON_THROW_ON_ERROR));
    }

    /** @return iterable<string, array{array<array-key, string>, string}> */
    public static function trees(): iterable
    {
        yield 'one word' => [['DNT' => '1'], '{"DNT":"1"}'];
        yield 'groups' => [
            ['SEC_FETCH_SITE' => 'none', 'DNT' => '1', 'SEC_FETCH_MODE' => 'navigate'],
            '{"SEC":{"FETCH_SITE":"none","FETCH_MODE":"navigate"},"DNT":"1"}',
        ];
        yield 'accept becomes lists' => [
            ['ACCEPT' => 'text/html, */*;q=0.8', 'ACCEPT_LANGUAGE' => 'de'],
            '{"ACCEPT":{"TYPE":["text\/html","*\/*;q=0.8"],"LANGUAGE":["de"]}}',
        ];
        yield 'accept is sorted by weight' => [
            ['ACCEPT_LANGUAGE' => 'fr;q=0.5, en; q=0.8, *;q=0, de, de-AT'],
            '{"ACCEPT":{"LANGUAGE":["de","de-AT","en; q=0.8","fr;q=0.5","*;q=0"]}}',
        ];
        yield 'word is also a group' => [
            ['UPGRADE_INSECURE_REQUESTS' => '1', 'UPGRADE' => 'h2c'],
            '{"UPGRADE":{"0":"h2c","INSECURE_REQUESTS":"1"}}',
        ];
        yield 'secrets' => [
            ['COOKIE' => 'a=b', 'AUTHORIZATION' => 'Basic x', 'PROXY_AUTHORIZATION' => 'Basic y'],
            '{"PROXY":{"AUTHORIZATION":"[hidden]"},"COOKIE":"[hidden]","AUTHORIZATION":"[hidden]"}',
        ];
        yield 'numbers as names' => [[0 => 'a', 'X_0' => 'b'], '{"X":{"0":"b"},"0":"a"}'];
        yield 'nothing' => [[], '{}'];
    }
}
