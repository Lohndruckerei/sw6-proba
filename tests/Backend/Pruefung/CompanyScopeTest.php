<?php

declare(strict_types=1);

namespace Lohndruckerei\Proba\Tests\Backend\Pruefung;

use Lohndruckerei\Proba\Service\Account\CompanyScope;
use PHPUnit\Framework\TestCase;

/**
 * Kollegen im Firmenkonto (Partnerportal 4c): lose Kopplung an `ld_partnerportal.customer_scope`.
 */
final class CompanyScopeTest extends TestCase
{
    private const ME = '0196000000007000800000000000aa01';
    private const COLLEAGUE = '0196000000007000800000000000AA02';

    public function testWithoutPortalOnlyTheOrderer(): void
    {
        self::assertSame([self::ME], (new CompanyScope())->customerIds(self::ME));
    }

    public function testPortalIdsAreNormalizedAndOwnComesFirst(): void
    {
        $portal = new class(self::COLLEAGUE) {
            /** @var list<array{string, string}> */
            public array $calls = [];

            public function __construct(private readonly string $colleague)
            {
            }

            /** @return array<mixed> */
            public function customerIds(string $customerId, string $permission): array
            {
                $this->calls[] = [$customerId, $permission];

                return [$this->colleague, $this->colleague, 'kein-id', 12];
            }
        };

        $ids = (new CompanyScope($portal))->customerIds(self::ME);

        self::assertSame([self::ME, strtolower(self::COLLEAGUE)], $ids);
        self::assertSame([[self::ME, 'orders.read']], $portal->calls);
    }

    public function testUploadAsksWithApprovalsRead(): void
    {
        $portal = new class() {
            /** @var list<array{string, string}> */
            public array $calls = [];

            /** @return array<mixed> */
            public function customerIds(string $customerId, string $permission): array
            {
                $this->calls[] = [$customerId, $permission];

                return [];
            }
        };

        self::assertSame([self::ME], (new CompanyScope($portal))->customerIds(self::ME, CompanyScope::UPLOAD));
        self::assertSame([[self::ME, 'approvals.read']], $portal->calls);
    }

    public function testPortalErrorOrWrongAnswerFallsBackToOrderer(): void
    {
        $failing = new class() {
            public function customerIds(string $customerId, string $permission): array
            {
                throw new \RuntimeException('Portal aus');
            }
        };
        $wrong = new class() {
            public function customerIds(string $customerId, string $permission): string
            {
                return 'alle';
            }
        };

        self::assertSame([self::ME], (new CompanyScope($failing))->customerIds(self::ME));
        self::assertSame([self::ME], (new CompanyScope($wrong))->customerIds(self::ME));
        self::assertSame([self::ME], (new CompanyScope(new \stdClass()))->customerIds(self::ME));
    }
}
