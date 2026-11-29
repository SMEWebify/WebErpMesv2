<?php

namespace App\Exports;

use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;

/**
 * Tôles entières et chutes en stock, une ligne par pièce (lignes de
 * `RemnantInventory::list()`, mêmes calculs que l'API des chutes). Nombres écrits
 * en nombres : Excel les additionne et les trie sans conversion.
 */
class SheetStockExport implements FromCollection, WithHeadings, WithMapping, ShouldAutoSize
{
    public function __construct(private readonly Collection $rows)
    {
    }

    /**
     * @return array<int, string>
     */
    public function headings(): array
    {
        return [
            __('stock_remnants.export.kind'),
            __('stock_remnants.export.product_code'),
            __('stock_remnants.export.product_label'),
            __('stock_remnants.export.material'),
            __('stock_remnants.export.thickness'),
            __('stock_remnants.export.x_size'),
            __('stock_remnants.export.y_size'),
            __('stock_remnants.export.qty'),
            __('stock_remnants.export.area'),
            __('stock_remnants.export.batch'),
            __('stock_remnants.export.heat_number'),
            __('stock_remnants.export.stock_line'),
            __('stock_remnants.export.location'),
            __('stock_remnants.export.unit_value'),
            __('stock_remnants.export.total_value'),
            __('stock_remnants.export.drawings'),
        ];
    }

    /**
     * @param  array<string, mixed>  $row
     * @return array<int, mixed>
     */
    public function map($row): array
    {
        $x = $row['x_size'] !== null ? (float) $row['x_size'] : null;
        $y = $row['y_size'] !== null ? (float) $row['y_size'] : null;
        $qty = (float) $row['qty'];

        return [
            $row['is_remnant'] ? __('stock_remnants.remnant') : __('stock_remnants.full_piece'),
            $row['product']['code'],
            $row['product']['label'],
            $row['product']['material'],
            $row['z_size'] !== null ? (float) $row['z_size'] : null,
            $x,
            $y,
            $qty,
            // Surface totale en m² (pièce × nombre), dimensions en mm.
            $x && $y ? round($x * $y * $qty / 1_000_000, 3) : null,
            $row['batch'],
            $row['heat_number'],
            $row['stock_line']['code'],
            $row['stock_line']['location'],
            $row['unit_value'],
            $row['unit_value'] !== null ? round($row['unit_value'] * $qty, 2) : null,
            implode(', ', array_column($row['drawings'], 'name')),
        ];
    }

    public function collection(): Collection
    {
        return $this->rows;
    }
}
