<?php

namespace App\Support;

/** Postman-Sammlung v2.1 aus der OpenAPI-Beschreibung (API-Standard D4); immer passend zur laufenden Version. */
final class PostmanCollection
{
    /** @return array<string, mixed> */
    public static function build(): array
    {
        /** @var array{info: array{title: string}, paths: array<string, array<string, array<string, mixed>>>} $spec */
        $spec = json_decode((string) file_get_contents(base_path('openapi/time-v1.json')), true, flags: JSON_THROW_ON_ERROR);
        $folders = [];
        foreach ($spec['paths'] as $path => $operations) {
            foreach ($operations as $method => $operation) {
                $folders[$operation['tags'][0]][] = [
                    'name' => $operation['summary'],
                    'request' => [
                        'method' => strtoupper($method),
                        'description' => $operation['description'],
                        'header' => self::headers($method, $operation),
                        'url' => ['raw' => '{{base_url}}'.preg_replace('/{(\w+)}/', ':$1', $path), 'host' => ['{{base_url}}'], 'path' => explode('/', ltrim((string) preg_replace('/{(\w+)}/', ':$1', $path), '/')), 'variable' => self::variables($operation)],
                    ] + (isset($operation['requestBody']) ? ['body' => ['mode' => 'raw', 'raw' => '{}', 'options' => ['raw' => ['language' => 'json']]]] : []),
                ];
            }
        }

        return [
            'info' => ['name' => $spec['info']['title'], 'schema' => 'https://schema.getpostman.com/json/collection/v2.1.0/collection.json'],
            'variable' => [['key' => 'base_url', 'value' => rtrim((string) config('app.url'), '/')]],
            'item' => array_map(fn (string $name, array $items): array => ['name' => $name, 'item' => $items], array_keys($folders), $folders),
        ];
    }

    /**
     * @param  array<string, mixed>  $operation
     * @return list<array{key: string, value: string}>
     */
    private static function headers(string $method, array $operation): array
    {
        $headers = [['key' => 'Accept', 'value' => 'application/json']];
        if ($method !== 'get') {
            $headers[] = ['key' => 'X-EduKSX-App', 'value' => 'time'];
        }
        foreach ($operation['parameters'] ?? [] as $parameter) {
            if ($parameter['in'] === 'header') {
                $headers[] = ['key' => $parameter['name'], 'value' => ''];
            }
        }

        return $headers;
    }

    /**
     * @param  array<string, mixed>  $operation
     * @return list<array{key: string, value: string}>
     */
    private static function variables(array $operation): array
    {
        $path = array_filter($operation['parameters'] ?? [], fn (array $parameter): bool => $parameter['in'] === 'path');

        return array_values(array_map(fn (array $parameter): array => ['key' => $parameter['name'], 'value' => ''], $path));
    }
}
