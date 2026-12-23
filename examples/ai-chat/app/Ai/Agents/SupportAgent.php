<?php

declare(strict_types=1);

namespace App\Ai\Agents;

use App\Ai\Tools\CheckOrderStatusTool;
use Exora\Ai\Agent;

class SupportAgent extends Agent
{
    public function instructions(): string
    {
        return 'Bantu pelanggan dengan singkat dan jelas dalam bahasa Indonesia. '
            . 'Gunakan tool check_order_status untuk mengecek pesanan; jangan mengarang status.';
    }

    public function tools(): array
    {
        return [new CheckOrderStatusTool()];
    }
}
