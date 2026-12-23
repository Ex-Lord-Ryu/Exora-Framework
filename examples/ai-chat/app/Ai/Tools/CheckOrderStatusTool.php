<?php

declare(strict_types=1);

namespace App\Ai\Tools;

use Exora\Ai\Tool\Tool;

class CheckOrderStatusTool extends Tool
{
    /** @var array<int, array{id: int, status: string, eta: string}> */
    protected array $orders = [
        1001 => ['id' => 1001, 'status' => 'shipped', 'eta' => '2026-12-25'],
        1002 => ['id' => 1002, 'status' => 'processing', 'eta' => '2026-12-28'],
        1003 => ['id' => 1003, 'status' => 'delivered', 'eta' => '2026-12-20'],
    ];

    public function name(): string
    {
        return 'check_order_status';
    }

    public function description(): string
    {
        return 'Check the delivery status of a customer order by its numeric id.';
    }

    public function parameters(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'order_id' => ['type' => 'integer', 'description' => 'Numeric order id, e.g. 1001'],
            ],
            'required' => ['order_id'],
        ];
    }

    public function handle(array $arguments): mixed
    {
        $id = (int) $arguments['order_id'];

        if (!isset($this->orders[$id])) {
            return ['error' => "Order {$id} not found."];
        }

        return $this->orders[$id];
    }
}
