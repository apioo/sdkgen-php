<?php
/*
 * SDKgen is a tool to automatically generate high quality SDKs.
 * For the current version and information visit <https://sdkgen.app>
 *
 * Copyright 2020-2023 Christoph Kappestein <christoph.kappestein@gmail.com>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Sdkgen\Client;

use Psr\Http\Message\StreamInterface;

/**
 * Multipart
 *
 * @author Christoph Kappestein <christoph.kappestein@gmail.com>
 * @link   https://sdkgen.app
 */
class Multipart
{
    /**
     * @var list<array{name: string, contents: StreamInterface|resource|string, headers?: array<string, string>, filename?: string}>
     */
    private array $parts = [];

    /**
     * @param StreamInterface|resource|string $contents
     * @param array<string, string>|null $headers
     */
    public function add(string $name, mixed $contents, ?string $fileName = null, ?array $headers = null): void
    {
        $part = [
            'name' => $name,
            'contents' => $contents,
        ];

        if ($headers !== null) {
            $part['headers'] = $headers;
        }

        if ($fileName !== null) {
            $part['filename'] = $fileName;
        }

        $this->parts[] = $part;
    }

    /**
     * @return list<array{name: string, contents: StreamInterface|resource|string, headers?: array<string, string>, filename?: string}>
     */
    public function getParts(): array
    {
        return $this->parts;
    }
}
