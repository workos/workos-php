<?php

declare(strict_types=1);

// @oagen-ignore-file

namespace Tests;

use PHPUnit\Framework\TestCase;
use WorkOS\PaginatedResponse;

class PaginatedResponseTest extends TestCase
{
    public function testIteratorToArrayKeepsItemsFromEveryPage(): void
    {
        $secondPage = PaginatedResponse::fromArray([
            'data' => [['id' => 'user_2']],
            'list_metadata' => ['after' => null],
        ]);
        $firstPage = PaginatedResponse::fromArray(
            [
                'data' => [['id' => 'user_1']],
                'list_metadata' => ['after' => 'user_1'],
            ],
            fetchPage: fn (array $params): PaginatedResponse => $secondPage,
        );

        $items = iterator_to_array($firstPage->autoPagingIterator());

        $this->assertSame([['id' => 'user_1'], ['id' => 'user_2']], $items);
    }
}
