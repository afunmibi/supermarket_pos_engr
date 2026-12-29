<?php

namespace App;

/**
 * Catalogue copy for the seeded product groups.
 *
 * The seeder and the description backfill migration share this single source so a
 * freshly seeded business and an existing one always show the same wording.
 */
class CatalogueDescriptions
{
    /**
     * Category name => description.
     *
     * @return array<string, string>
     */
    public static function categories(): array
    {
        return [
            'Beer' => 'Lager, stout and premium ales sold chilled or by the crate.',
            'Stout & Malt' => 'Malt drinks and stouts — Malta Guinness, Maltina, Amstel and Harp.',
            'Soft Drinks' => 'Coca-Cola, Pepsi, Fanta, Sprite, 7Up and Mirinda in PET bottles and cans.',
            'Water' => 'Eva, Swan, Ragolis and 19 litre dispenser refill water.',
            'Energy Drinks' => 'Red Bull, Monster and Bullet energy drinks for on-the-go buyers.',
            'Wine & Spirits' => 'Gin, wine and other spirits sold by the bottle to retailers and hotels.',
            'Bitters' => 'Action, Alomo, Yoyo, Ruzu and Orijin herbal bitters.',
            'Juice & Nectar' => 'Chivita, Chi Exotic and Five Alive fruit juices and nectars.',
            'Ice & Mixers' => 'Block ice, tonic water and cocktail mixers sold alongside drinks.',
        ];
    }

    /**
     * Brand name => description.
     *
     * @return array<string, string>
     */
    public static function brands(): array
    {
        return [
            'Nigerian Breweries' => 'Nigeria\'s largest brewer — Star, Gulder, Life and 33 Export lagers.',
            'Guinness Nigeria' => 'Guinness Foreign Extra Stout, Malta Guinness and Harp lager.',
            'Trophy' => 'Trophy Lager, the flagship pale lager of Nigerian Breweries.',
            'Coca-Cola' => 'Coca-Cola, Fanta, Sprite and Schweppes soft drinks and mixers.',
            'PepsiCo' => 'Pepsi, 7Up and Mirinda soft drinks and juices.',
            'Chi' => 'Chi Exotic juice, a leading fruit drink brand in Nigeria.',
            "Seagram's" => "Seagram's dry gin for the spirits shelf and the cocktail trade.",
            'Action Bitters' => 'Action herbal bitters, one of Nigeria\'s best selling bitters brands.',
            'Alomo Bitters' => 'Alomo bitters, a popular herbal bitter with a strong local following.',
            'Red Bull' => 'Red Bull energy drink for sports, gaming and long working hours.',
            'Monster Energy' => 'Monster Energy, a premium energy drink range.',
            'Bullet Energy' => 'Bullet energy drink, an affordable local energy brand.',
            "Gordon's" => "Gordon's London Dry Gin — a classic premium gin.",
            'Chelsea' => 'Chelsea Dry Gin, a value-for-money dry gin brand.',
            "Lord's" => "Lord's Dry Gin — affordable gin for everyday mixing and retail.",
            'Orijin' => 'Orijin bitters, a herbal bitter with a distinctive spicy kick.',
            'Yoyo' => 'Yoyo bitters, a modern herbal bitters brand with a loyal following.',
            'Ruzu' => 'Ruzu herbal bitters, a fast moving bitters brand across Nigeria.',
            'Generic' => 'Unbranded and off-the-shelf stock for value conscious buyers.',
        ];
    }

    /**
     * Product name => description.
     *
     * @return array<string, string>
     */
    public static function products(): array
    {
        return [
            // Beer
            'Trophy Lager 60cl Bottle' => 'Smooth Nigerian pale lager in a 60cl returnable bottle — the house favourite for crates.',
            'Trophy Lager 50cl Can' => 'Trophy Lager in a 50cl can, chill and sell by the unit.',
            'Heineken 60cl Bottle' => 'Premium Dutch lager with a hoppy finish, sold chilled in 60cl bottles.',
            'Heineken 50cl Can' => 'Heineken lager in a 50cl can for on-the-go and retail trade.',
            'Star Lager 60cl Bottle' => 'The classic 33 Export stable lager in a 60cl bottle, one of the fastest moving lines.',
            'Star Lager 50cl Can' => 'Star Lager in a 50cl can for the beverage aisle.',
            'Gulder 60cl Bottle' => 'Bright, easy drinking lager in a 60cl bottle that sells well by the crate.',
            'Life Continental Lager 60cl Bottle' => 'Maltier continental style lager in a 60cl bottle.',
            'Goldberg 60cl Bottle' => 'A light, refreshing lager in a 60cl bottle at an attractive everyday price.',
            '33 Export Lager 60cl Bottle' => 'Nigerian Breweries flagship pale lager in a 60cl bottle.',
            'Satzenbrau 60cl Bottle' => 'Nigerian Breweries lager in a 60cl bottle, a dependable volume seller.',
            'Desperados 50cl Can' => 'Mexican lager with a hint of lime in a 50cl can.',

            // Stout & Malt
            'Guinness Foreign Extra Stout 60cl' => 'The original Irish dry stout, 60cl bottle — slow moving but high value.',
            'Guinness Stout 50cl Can' => 'Guinness Foreign Extra Stout in a 50cl can.',
            'Harp Lager 60cl Bottle' => 'Crisp lager from the Guinness stable in a 60cl bottle.',
            'Maltina 33cl Can' => 'Rich malt drink in a 33cl can — a household name and a dependable mover.',
            'Malta Guinness 33cl Can' => 'Malta Guinness malt drink in a 33cl can for the beverage cooler.',
            'Amstel Malta 33cl Can' => 'Amstel malt drink in a 33cl can.',
            'Malta Guinness PET 60cl' => 'Malta Guinness in a 60cl PET bottle for retailers who prefer plastic.',

            // Soft Drinks
            'Coca-Cola 50cl PET' => 'Classic Coca-Cola in a 50cl PET bottle.',
            'Fanta Orange 50cl PET' => 'Orange flavoured soda in a 50cl PET bottle.',
            'Sprite 50cl PET' => 'Lemon-lime soda in a 50cl PET bottle.',
            'Coca-Cola 1.5L' => 'Family size Coca-Cola in a 1.5L PET bottle.',
            'Fanta Orange 1.5L' => 'Family size Fanta Orange in a 1.5L PET bottle.',
            'Sprite 1.5L' => 'Family size Sprite in a 1.5L PET bottle.',
            'Pepsi 50cl PET' => 'Pepsi cola in a 50cl PET bottle.',
            '7Up 50cl PET' => '7Up lemon-lime soda in a 50cl PET bottle.',
            'Mirinda 50cl PET' => 'Mirinda orange soda in a 50cl PET bottle.',
            'Schweppes Chapman 33cl Can' => 'Schweppes Chapman cocktail mixer in a 33cl can.',
            'Coca-Cola 35cl Can' => 'Coca-Cola in a 35cl slim can for small volume sales.',

            // Water
            'Eva Water 75cl' => 'Eva purified table water in a 75cl PET bottle.',
            'Eva Water 1.5L' => 'Eva purified table water in a 1.5L PET bottle.',
            'Swan Water 75cl' => 'Swan purified table water in a 75cl PET bottle.',
            'Ragolis Water 75cl' => 'Ragolis purified table water in a 75cl PET bottle.',
            'Dispenser Water 19L Refill' => '19 litre dispenser bottle for office and home refill trade.',

            // Energy Drinks
            'Red Bull 25cl Can' => 'Red Bull energy drink in a 25cl slim can — the volume pack for retailers.',
            'Monster Energy 50cl Can' => 'Monster Energy in a 50cl can for sports, gaming and long working hours.',
            'Bullet Energy 50cl Can' => 'Bullet energy drink in a 50cl can — an affordable local alternative.',

            // Wine & Spirits
            "Seagram's Gin 75cl" => "Seagram's dry gin in a 75cl bottle for the spirits shelf and cocktail trade.",
            "Gordon's London Dry Gin 70cl" => "Gordon's London Dry Gin in a 70cl bottle — a classic premium gin.",
            'Chelsea Dry Gin 75cl' => 'Chelsea dry gin in a 75cl bottle, a value-for-money spirit line.',
            "Lord's Dry Gin 75cl" => "Lord's dry gin in a 75cl bottle, affordable gin for everyday mixing.",
            'Orijin Bitters 75cl' => 'Orijin herbal bitters in a 75cl bottle with a distinctive spicy kick.',

            // Bitters
            'Action Bitters 100ml' => 'Action herbal bitters in a 100ml pocket bottle.',
            'Action Bitters 200ml' => 'Action herbal bitters in a 200ml bottle — one of Nigeria\'s best selling bitters.',
            'Alomo Bitters 200ml' => 'Alomo herbal bitters in a 200ml bottle with a strong local following.',
            'Yoyo Bitters 200ml' => 'Yoyo herbal bitters in a 200ml bottle.',
            'Ruzu Herbal Bitters 200ml' => 'Ruzu herbal bitters in a 200ml bottle, a fast moving bitters line.',

            // Juice & Nectar
            'Chivita 100% Juice 1L' => 'Chivita 100% fruit juice in a 1L pack.',
            'Chi Exotic 1L' => 'Chi Exotic fruit nectar in a 1L pack.',
            'Five Alive Citrus 1L' => 'Five Alive citrus juice in a 1L pack.',

            // Ice & Mixers
            'Ice Block 5kg' => '5kg block of pure ice sold in bags for events and retailers.',
            'Chapman Mix 1L' => 'Chapman cocktail mixer in a 1L bottle for the home bar.',
            'Schweppes Tonic Water 33cl' => 'Schweppes tonic water in a 33cl can, sold alongside the spirits.',
        ];
    }

    /**
     * Expense category name => description.
     *
     * @return array<string, string>
     */
    public static function expenseCategories(): array
    {
        return [
            'Shop Rent' => 'Monthly rent paid for the shop premises.',
            'Electricity' => 'Power bills for the shop floor and the cold room.',
            'Internet' => 'Monthly internet and data subscription for the business.',
            'Transport' => 'Fuel and transport used to move stock and run errands.',
            'Staff Salary' => 'Wages paid to the shop, warehouse and field staff.',
            'Generator Fuel' => 'Diesel and lubricants for the backup generator.',
            'Chilling & Ice' => 'Running cost of the freezers and the block ice supply.',
            'Crates & Empties' => 'Crate deposits and replacements for empty bottles.',
            'Packaging' => 'Nylon bags, cartons and other packaging material.',
            'Security' => 'Security guard services and surveillance levy.',
            'Miscellaneous' => 'Any other running cost that does not fit elsewhere.',
        ];
    }

    /**
     * The wording shown for a category, whether it is part of the seeded
     * catalogue or a group the user added later.
     */
    public static function forCategory(string $name): string
    {
        $name = trim($name);
        $descriptions = self::categories();

        if (isset($descriptions[$name])) {
            return $descriptions[$name];
        }

        return "Products in the {$name} group.";
    }

    /**
     * The wording shown for a brand, whether it is part of the seeded
     * catalogue or a manufacturer the user added later.
     */
    public static function forBrand(string $name): string
    {
        $name = trim($name);
        $descriptions = self::brands();

        if (isset($descriptions[$name])) {
            return $descriptions[$name];
        }

        return "Products supplied under the {$name} brand.";
    }

    /**
     * The wording shown for an expense category.
     */
    public static function forExpenseCategory(string $name): string
    {
        $name = trim($name);
        $descriptions = self::expenseCategories();

        if (isset($descriptions[$name])) {
            return $descriptions[$name];
        }

        return "Running cost recorded under {$name}.";
    }

    /**
     * The wording shown for a product.
     *
     * Seeded items keep their hand written copy. Anything else is described
     * from the product itself, so a description is never left blank.
     */
    public static function forProduct(
        string $name,
        ?string $categoryName = null,
        ?string $brandName = null,
    ): string {
        $name = trim($name);
        $descriptions = self::products();

        if (isset($descriptions[$name])) {
            return $descriptions[$name];
        }

        $description = $name;

        // Do not repeat the brand when the product name already carries it.
        if ($brandName && ! str_contains(strtolower($name), strtolower($brandName))) {
            $description = "{$brandName} {$name}";
        }

        if ($categoryName) {
            return "{$description} in the {$categoryName} range.";
        }

        return "{$description} sold in the shop.";
    }
}
