<?php

// SPDX-FileCopyrightText: Delta-QA
// SPDX-License-Identifier: GPL-2.0-or-later

declare(strict_types=1);

namespace DeltaQa\Cms\Core\Tests\Unit;

use DeltaQa\Cms\Core\CmsApiClient;
use DeltaQa\Cms\Core\Exception\ErrorCode;
use DeltaQa\Cms\Core\Model\Cms;
use DeltaQa\Cms\Core\Model\PageOrigin;
use DeltaQa\Cms\Core\Model\Update;
use DeltaQa\Cms\Core\Model\UpdateKind;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Yaml\Yaml;

/**
 * The contract is the source of truth: what the core repeats of it — the error codes, the enumerations, the
 * operations — is compared to it here.
 */
final class ContractMirrorUnitTest extends TestCase
{
    /** @var array<array-key, mixed> */
    private static array $contract;

    public static function setUpBeforeClass(): void
    {
        $contract = Yaml::parseFile(__DIR__ . '/../../../../contract/openapi/v1.yaml');
        self::assertIsArray($contract);
        self::$contract = $contract;
    }

    public function testTheErrorCodesAreTheOnesOfTheContract(): void
    {
        self::assertSame(self::enum('ErrorCode'), array_map(static fn (ErrorCode $c): string => $c->value, ErrorCode::cases()));
    }

    public function testTheEnumerationsAreTheOnesOfTheContract(): void
    {
        self::assertSame(self::enum('Cms'), array_map(static fn (Cms $c): string => $c->value, Cms::cases()));
        self::assertSame(self::enum('UpdateKind'), array_map(static fn (UpdateKind $c): string => $c->value, UpdateKind::cases()));
        self::assertSame(self::enum('PageOrigin'), array_map(static fn (PageOrigin $c): string => $c->value, PageOrigin::cases()));
    }

    public function testAnUpdateNamesAsManyItemsAsTheContractAccepts(): void
    {
        self::assertSame(self::at(['components', 'schemas', 'UpdateRequest', 'properties', 'items', 'maxItems']), Update::MAX_ITEMS);
    }

    public function testTheClientHasOneMethodPerOperationOfTheContract(): void
    {
        $operations = [];
        $paths = self::$contract['paths'] ?? null;
        self::assertIsArray($paths);
        foreach ($paths as $path) {
            self::assertIsArray($path);
            foreach ($path as $operation) {
                if (is_array($operation) && isset($operation['operationId']) && is_string($operation['operationId'])) {
                    $operations[] = $operation['operationId'];
                }
            }
        }
        $methods = array_map(
            static fn (\ReflectionMethod $m): string => $m->getName(),
            array_filter(
                (new \ReflectionClass(CmsApiClient::class))->getMethods(\ReflectionMethod::IS_PUBLIC),
                static fn (\ReflectionMethod $m): bool => !$m->isConstructor(),
            ),
        );
        sort($operations);
        sort($methods);

        self::assertSame($operations, $methods);
    }

    /**
     * @param list<string> $keys the path to a value of the contract
     */
    private static function at(array $keys): mixed
    {
        $value = self::$contract;
        foreach ($keys as $key) {
            self::assertIsArray($value);
            self::assertArrayHasKey($key, $value);
            $value = $value[$key];
        }

        return $value;
    }

    /**
     * @return list<string>
     */
    private static function enum(string $schema): array
    {
        $values = self::at(['components', 'schemas', $schema, 'enum']);
        self::assertIsArray($values);
        $strings = [];
        foreach ($values as $value) {
            self::assertIsString($value);
            $strings[] = $value;
        }

        return $strings;
    }
}
