<?php

declare(strict_types=1);

namespace Exora\Pdf\Templates;

use Exora\Pdf\Column;
use Exora\Pdf\Content;
use Exora\Pdf\Document;
use Exora\Pdf\Format;
use Exora\Pdf\Template;

/**
 * Data: "period", "employee" (name, id, position, department), "earnings" and
 * "deductions" (label => amount), "net" (earnings less deductions when left
 * out), "date", "method", "signer", "currency".
 *
 * Tax and other sums are the application's job; this only shows them.
 */
class Payslip extends Template
{
    protected string $heading = 'Payslip';

    protected string $netLabel = 'Net pay';

    public function build(Document $pdf): void
    {
        $employee = (array) $this->required('employee');
        $earnings = $this->amounts('earnings');
        $deductions = $this->amounts('deductions');
        $earned = array_sum(array_column($earnings, 'amount'));
        $deducted = array_sum(array_column($deductions, 'amount'));
        $net = is_numeric($this->get('net')) ? (float) $this->get('net') : $earned - $deducted;

        if ($earnings === []) {
            $this->required('earnings');
        }

        $this->start($pdf, $this->heading);
        $pdf->columns([
            fn (Content $left) => $this->details($left, [
                'Name' => $employee['name'] ?? null,
                'ID' => $employee['id'] ?? null,
                'Position' => $employee['position'] ?? null,
                'Department' => $employee['department'] ?? null,
            ]),
            fn (Content $right) => $this->details($right, [
                'Period' => $this->required('period'),
                'Date' => Format::date($this->get('date')),
                'Payment method' => $this->get('method'),
            ], 'right'),
        ]);
        $pdf->columns([
            fn (Content $left) => $this->side($left, 'Earnings', $earnings),
            fn (Content $right) => $this->side($right, 'Deductions', $deductions),
        ]);

        $totals = $deductions === [] ? [] : [
            $this->label('Total earnings') => $earned,
            $this->label('Total deductions') => $deducted,
        ];
        $pdf->totals($totals + [$this->label($this->netLabel) => $net], $this->currency());
        $this->words($pdf, $net);
        $this->notes($pdf);
        $this->sign($pdf, [
            $this->label('Employee') => (string) ($employee['name'] ?? ''),
            $this->label('Employer') => $this->text('signer'),
        ]);
    }

    /**
     * @return list<array{label: string, amount: float}>
     */
    private function amounts(string $key): array
    {
        $result = [];

        foreach ((array) $this->get($key, []) as $label => $amount) {
            $result[] = ['label' => (string) $label, 'amount' => $this->number($amount)];
        }

        return $result;
    }

    /**
     * @param list<array{label: string, amount: float}> $rows
     */
    private function side(Content $content, string $heading, array $rows): void
    {
        if ($rows !== []) {
            $content->heading($this->label($heading))->table($rows, [
                'label' => Column::text($this->label('Description')),
                'amount' => Column::money($this->label('Amount'), $this->currency()),
            ]);
        }
    }
}
