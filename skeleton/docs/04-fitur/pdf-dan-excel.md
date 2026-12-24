# Contoh: PDF dan Excel

Salin ke proyek, lalu sesuaikan dengan data Anda. Panduan lengkap ada di
`vendor/exora/exora/packages/console/resources/docs/` (`14-pdf.md`,
`15-excel.md`).

## Route

Di `routes/web.php`:

```php
use App\Http\Controllers\ReportController;

Route::group(['middleware' => ['auth']], function (): void {
    Route::get('/reports/activity.pdf', [ReportController::class, 'pdf']);
    Route::get('/reports/activity.xlsx', [ReportController::class, 'excel']);
});
```

## Controller

`app/Http/Controllers/ReportController.php`, mengunduh riwayat akun yang sedang
masuk:

```php
<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Support\ActivityLog;
use Exora\Excel\Excel;
use Exora\Http\Request;
use Exora\Http\Response;
use Exora\Pdf\Pdf;

class ReportController
{
    private const COLUMNS = ['event' => 'Event', 'device' => 'Device', 'time' => 'Time'];

    public function pdf(Request $request): Response
    {
        return Pdf::make()
            ->title('Activity')
            ->table($this->rows($request), self::COLUMNS)
            ->download('activity.pdf');
    }

    public function excel(Request $request): Response
    {
        return Excel::make()
            ->sheet('Activity', $this->rows($request), self::COLUMNS)
            ->freezeHeader()
            ->autoFilter()
            ->download('activity.xlsx');
    }

    private function rows(Request $request): array
    {
        $user = $request->getAttribute('user');

        return array_map(
            static fn (array $row): array => array_combine(array_keys(self::COLUMNS), array_values($row)),
            ActivityLog::latest($user->getAuthIdentifier()),
        );
    }
}
```

## Faktur

```bash
php exora make:pdf InvoicePdf
```
