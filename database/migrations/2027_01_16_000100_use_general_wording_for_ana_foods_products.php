<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /** The seeded wording that named a region, and its general replacement. */
    private const NAMES = [
        'Long Fish Crackers (Getes) — 120g' => 'Long Fish Crackers — 120g',
        'Long Fish Crackers (Getes) — 250g' => 'Long Fish Crackers — 250g',
        'Fish Ball Crackers (Getes) — 250g' => 'Fish Ball Crackers — 250g',
        'Fish Ball Crackers (Getes) — 120g' => 'Fish Ball Crackers — 120g',
        'Bangka White Peppercorns — 600g' => 'White Peppercorns — 600g',
    ];

    private const DESCRIPTIONS = [
        'Authentic Bangka-style elongated mackerel fish crackers (getes) crafted with tapioca flour, real mackerel paste, and aromatic garlic. Light, savoury crunch ready for retail display.' => 'Long mackerel fish crackers made with tapioca flour, real mackerel paste and garlic. Light, savoury crunch, ready for retail display.',
        'Family-size 250g pouch of Bangka Long Fish Crackers made with 25% mackerel paste and crisp tapioca flour. Sealed clear pouches designed for Asian grocers and pantry aisles.' => 'Family-size 250g pouch of long fish crackers made with 25% mackerel paste and crisp tapioca flour. Sealed clear pouches that suit grocers and pantry aisles.',
        'Golden puffed Bangka Fish Ball Crackers (getes bulat) delivering rich umami mackerel flavour in a shareable 250g pack. Popular across grocers and restaurants.' => 'Golden, puffed round fish crackers with a rich mackerel flavour in a shareable 250g pack. A good fit for grocers and restaurants.',
        'Handy 120g grab-and-go pouch of crisp Bangka Fish Ball Crackers with authentic garlic-mackerel seasoning and generous shelf life.' => 'Handy 120g grab-and-go pouch of crisp round fish crackers with garlic and mackerel seasoning.',
        '100% pure whole Muntok-region white peppercorns harvested in Bangka, Indonesia. Fragrant, clean heat prized by home cooks, commercial kitchens, and specialty stores.' => '100% whole white peppercorns. Fragrant, clean heat for home cooks, commercial kitchens and specialty stores.',
        'Finely milled 100% Bangka white pepper packed in clear 75g tabletop shaker jars for effortless seasoning in home kitchens and cafes.' => 'Finely milled 100% white pepper in clear 75g tabletop shaker jars, for easy seasoning in home kitchens and cafes.',
    ];

    /** Texts that staff have rewritten don't match, and stay. Orders and invoices keep the names they were made with. */
    public function up(): void
    {
        $company = DB::table('companies')->where('code', config('store.company'))->value('id');
        if (! $company) {
            return;
        }
        $products = fn () => DB::table('products')->where('company_id', $company);
        foreach (self::NAMES as $old => $new) {
            $products()->where('name', $old)->update(['name' => $new]);
        }
        foreach (self::DESCRIPTIONS as $old => $new) {
            $products()->where('description', $old)->update(['description' => $new]);
        }
        $products()->where('origin', 'Bangka, Indonesia')->update(['origin' => 'Indonesia']);

        $categories = fn (string $name) => DB::table('product_categories')->where('company_id', $company)->whereNull('parent_id')->where('name', $name);
        if ($categories('Fish Crackers')->doesntExist()) {
            $categories('Fish Crackers (Getes)')->update(['name' => 'Fish Crackers']);
        }
    }

    public function down(): void
    {
        // Wording only; nothing depends on the old texts.
    }
};
