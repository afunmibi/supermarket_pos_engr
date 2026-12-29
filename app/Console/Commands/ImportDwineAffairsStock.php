<?php

namespace App\Console\Commands;

use App\Models\Branch;
use App\Models\Category;
use App\Models\Product;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use ZipArchive;

class ImportDwineAffairsStock extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'stock:import-branch
                            {branch=2 : Target branch ID or name (1 for Main Store, 2 for D-Wine Affairs)}
                            {--file= : Path to the Excel file (defaults to public/storage/product_list_main/d-wine affairs/Stock_Inventory_Corrected.xlsx)}
                            {--keep-existing : Do not erase existing products before importing}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Import inventory for a branch from Stock_Inventory_Corrected.xlsx';

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $branchParam = $this->argument('branch');

        if ((string) $branchParam === '1' || in_array(strtolower((string) $branchParam), ['main', 'main store', 'main office', 'hq'], true)) {
            $branch = Branch::where('is_default', 1)->orWhere('id', 1)->first();
        } else {
            $branch = Branch::where('id', $branchParam)
                ->orWhere('name', $branchParam)
                ->orWhere('name', "d'wine affairs")
                ->first();
        }

        if (! $branch) {
            $this->error("Branch '{$branchParam}' was not found.");

            return self::FAILURE;
        }

        $this->info("Target Branch: [{$branch->id}] {$branch->name} (Business ID: {$branch->business_id})");

        $defaultPrivatePath = storage_path('app/private/product_list_main/d-wine affairs/Stock_Inventory_Corrected.xlsx');
        $defaultPublicPath = public_path('storage/product_list_main/d-wine affairs/Stock_Inventory_Corrected.xlsx');
        $filePath = $this->option('file') ?: (file_exists($defaultPrivatePath) ? $defaultPrivatePath : $defaultPublicPath);

        if (! file_exists($filePath)) {
            $this->error("File not found at: {$filePath}");

            return self::FAILURE;
        }

        $this->info("Loading Excel file: {$filePath}");

        $rows = $this->readExcelSheet($filePath);

        if (empty($rows)) {
            $this->error('No rows could be read from the Excel sheet.');

            return self::FAILURE;
        }

        // Header row is index 1
        $header = array_shift($rows);
        $this->info('Columns detected: '.implode(', ', array_filter($header)));

        $items = [];
        foreach ($rows as $rowNum => $cols) {
            $itemName = trim($cols['A'] ?? '');
            if ($itemName === '') {
                continue;
            }

            $size = trim($cols['B'] ?? '');
            $cartons = (int) ($cols['C'] ?? 0);
            $loose = (int) ($cols['D'] ?? 0);
            $packSize = (int) ($cols['E'] ?? 1);
            if ($packSize <= 0) {
                $packSize = 1;
            }

            $totalPieces = (int) ($cols['F'] ?? (($cartons * $packSize) + $loose));
            $categoryName = trim($cols['G'] ?? 'General');
            $notes = trim($cols['H'] ?? '');

            $fullName = $itemName;
            if ($size !== '' && stripos($itemName, $size) === false) {
                $fullName = "{$itemName} {$size}";
            }

            $items[] = [
                'row' => $rowNum,
                'raw_name' => $itemName,
                'name' => $fullName,
                'size' => $size,
                'full_cartons' => $cartons,
                'loose_pieces' => $loose,
                'pieces_per_carton' => $packSize,
                'current_stock' => $totalPieces,
                'category' => $categoryName,
                'notes' => $notes,
            ];
        }

        $this->info('Parsed '.count($items).' valid products from Excel.');

        // Preload prices across all existing products before erasing, so we preserve known prices
        $priceMap = Product::where('business_id', $branch->business_id)
            ->whereNotNull('selling_price')
            ->where('selling_price', '>', 0)
            ->get(['name', 'cost_price', 'selling_price', 'wholesale_price', 'carton_cost_price', 'carton_price', 'three_piece_price'])
            ->keyBy(fn ($p) => strtolower(trim($p->name)));

        if (! $this->option('keep-existing')) {
            $this->warn("Erasing existing products for branch '{$branch->name}'...");
            $deleted = Product::where('branch_id', $branch->id)->forceDelete();
            $this->info("Erased {$deleted} old products.");
        }

        DB::beginTransaction();

        try {
            $createdCount = 0;
            $categoryCache = [];

            $prefix = match ((int) $branch->id) {
                1 => 'HQ',
                2 => 'DWA',
                default => 'BR'.$branch->id,
            };

            foreach ($items as $idx => $item) {
                $catName = $item['category'];
                if (! isset($categoryCache[$catName])) {
                    $categoryCache[$catName] = Category::firstOrCreate(
                        [
                            'business_id' => $branch->business_id,
                            'name' => $catName,
                        ],
                        [
                            'slug' => Str::slug($catName),
                            'is_active' => true,
                        ]
                    );
                }

                $category = $categoryCache[$catName];

                $skuNumber = str_pad($idx + 1, 4, '0', STR_PAD_LEFT);
                $sku = "{$prefix}-{$skuNumber}";
                $barcode = '200'.str_pad($branch->id, 2, '0', STR_PAD_LEFT).str_pad($idx + 1, 8, '0', STR_PAD_LEFT);

                // Determine unit
                $unit = 'pcs';
                $lowerCat = strtolower($catName);
                $lowerName = strtolower($item['name']);

                if (str_contains($lowerCat, 'cigarette')) {
                    $unit = 'pack';
                } elseif (str_contains($lowerName, 'can') || str_contains($lowerCat, 'can')) {
                    $unit = 'can';
                } elseif (
                    str_contains($lowerCat, 'beer') ||
                    str_contains($lowerCat, 'wine') ||
                    str_contains($lowerCat, 'spirit') ||
                    str_contains($lowerCat, 'whisky') ||
                    str_contains($lowerCat, 'vodka') ||
                    str_contains($lowerCat, 'gin') ||
                    str_contains($lowerCat, 'brandy') ||
                    str_contains($lowerCat, 'cognac') ||
                    str_contains($lowerCat, 'aperitif') ||
                    str_contains($lowerCat, 'bitter') ||
                    str_contains($lowerCat, 'liqueur') ||
                    str_contains($lowerCat, 'schnapps') ||
                    str_contains($lowerCat, 'tequila') ||
                    str_contains($lowerCat, 'juice') ||
                    str_contains($lowerCat, 'drink')
                ) {
                    $unit = 'bottle';
                }

                // Try matching price from existing catalogue
                $matchedPrice = $priceMap->get(strtolower($item['name']))
                    ?? $priceMap->get(strtolower($item['raw_name']));

                $costPrice = $matchedPrice ? $matchedPrice->cost_price : 0.00;
                $sellingPrice = $matchedPrice ? $matchedPrice->selling_price : 0.00;
                $wholesalePrice = $matchedPrice ? $matchedPrice->wholesale_price : null;
                $cartonCostPrice = $matchedPrice ? $matchedPrice->carton_cost_price : null;
                $cartonPrice = $matchedPrice ? $matchedPrice->carton_price : null;
                $threePiecePrice = $matchedPrice ? $matchedPrice->three_piece_price : null;

                // If pack size > 1 and carton prices are empty, compute sensible defaults
                if ($item['pieces_per_carton'] > 1) {
                    if ((! $cartonCostPrice || $cartonCostPrice == 0) && $costPrice > 0) {
                        $cartonCostPrice = $costPrice * $item['pieces_per_carton'];
                    }
                    if ((! $cartonPrice || $cartonPrice == 0) && $sellingPrice > 0) {
                        $cartonPrice = $sellingPrice * $item['pieces_per_carton'];
                    }
                    if ((! $threePiecePrice || $threePiecePrice == 0) && $sellingPrice > 0) {
                        $threePiecePrice = $sellingPrice * 3;
                    }
                }

                $descriptionParts = [
                    "Pack size: {$item['pieces_per_carton']} pcs/carton",
                    "Stock breakdown: {$item['full_cartons']} full carton(s), {$item['loose_pieces']} loose piece(s)",
                ];
                if ($item['notes'] !== '') {
                    $descriptionParts[] = "Note: {$item['notes']}";
                }
                $description = implode('. ', $descriptionParts);

                Product::create([
                    'business_id' => $branch->business_id,
                    'branch_id' => $branch->id,
                    'category_id' => $category->id,
                    'created_by' => 1,
                    'name' => $item['name'],
                    'sku' => $sku,
                    'barcode' => $barcode,
                    'description' => $description,
                    'cost_price' => $costPrice,
                    'selling_price' => $sellingPrice,
                    'wholesale_price' => $wholesalePrice,
                    'carton_cost_price' => $cartonCostPrice,
                    'carton_price' => $cartonPrice,
                    'three_piece_price' => $threePiecePrice,
                    'pieces_per_carton' => $item['pieces_per_carton'],
                    'current_stock' => $item['current_stock'],
                    'minimum_stock' => 5,
                    'unit' => $unit,
                    'status' => 'active',
                    'stock_status' => $item['current_stock'] > 0 ? 'in_stock' : 'out_of_stock',
                ]);

                $createdCount++;
            }

            DB::commit();

            $this->info("Successfully imported {$createdCount} products for '{$branch->name}'!");
            $this->table(
                ['Category', 'Products Count', 'Total Stock (Pieces)'],
                Product::where('branch_id', $branch->id)
                    ->join('categories', 'products.category_id', '=', 'categories.id')
                    ->select('categories.name as cat_name', DB::raw('count(*) as count'), DB::raw('sum(current_stock) as total_stock'))
                    ->groupBy('categories.name')
                    ->orderBy('categories.name')
                    ->get()
                    ->toArray()
            );

            return self::SUCCESS;
        } catch (\Throwable $e) {
            DB::rollBack();
            $this->error('Import failed: '.$e->getMessage());

            return self::FAILURE;
        }
    }

    /**
     * Read Sheet1 from .xlsx directly using ZipArchive and SimpleXML.
     *
     * @return array<int, array<string, string>>
     */
    private function readExcelSheet(string $filePath): array
    {
        $zip = new ZipArchive;
        if ($zip->open($filePath) !== true) {
            return [];
        }

        $sharedStrings = [];
        if ($zip->locateName('xl/sharedStrings.xml') !== false) {
            $xml = simplexml_load_string($zip->getFromName('xl/sharedStrings.xml'));
            if ($xml) {
                foreach ($xml->si as $si) {
                    $text = '';
                    if (isset($si->t)) {
                        $text = (string) $si->t;
                    } elseif (isset($si->r)) {
                        foreach ($si->r as $r) {
                            $text .= (string) $r->t;
                        }
                    }
                    $sharedStrings[] = $text;
                }
            }
        }

        $sheetContent = $zip->getFromName('xl/worksheets/sheet1.xml');
        if (! $sheetContent) {
            $zip->close();

            return [];
        }

        $sheetXml = simplexml_load_string($sheetContent);
        $rows = [];

        if ($sheetXml && isset($sheetXml->sheetData->row)) {
            foreach ($sheetXml->sheetData->row as $row) {
                $rowNum = (int) $row['r'];
                $cols = [];
                foreach ($row->c as $cell) {
                    $cellRef = (string) $cell['r'];
                    $colLetter = preg_replace('/[0-9]/', '', $cellRef);
                    $type = (string) $cell['t'];

                    $val = '';
                    if ($type === 'inlineStr' && isset($cell->is->t)) {
                        $val = (string) $cell->is->t;
                    } elseif ($type === 's') {
                        $idx = (int) $cell->v;
                        $val = $sharedStrings[$idx] ?? '';
                    } elseif (isset($cell->v)) {
                        $val = (string) $cell->v;
                    }

                    $cols[$colLetter] = trim($val);
                }
                $rows[$rowNum] = $cols;
            }
        }

        $zip->close();

        return $rows;
    }
}
