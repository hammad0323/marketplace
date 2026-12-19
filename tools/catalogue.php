<?php
/**
 * Beglet catalogue — products photographed in "Wallet Studio Photos Batch 2".
 * Single source for tools/process-product-photos.py (image file names) and
 * tools/build-sample-data.php (SQL).
 *
 * 'photos' lists original photo IDs (IMG_20261212_<id>_studio.jpg); the first is the main image.
 * Prices are PLACEHOLDERS — set real prices in Admin → Products.
 */
return [
    'categories' => [
        ['slug' => 'gift-sets', 'name' => '4-in-1 Gift Sets', 'short' => 'A long wallet, two card wallets and a key chain, matched in one presentation box.', 'type' => 'Gift set', 'hero' => '113815_010'],
        ['slug' => 'womens-long-wallets', 'name' => "Women's Long Wallets", 'short' => 'Long wallets with snap closures, painted artwork and beaded charms.', 'type' => 'Long wallet', 'hero' => '104002_058'],
        ['slug' => 'mobile-wallets', 'name' => 'Mobile Wallets', 'short' => 'Tall wallets with room for your phone, cards and notes.', 'type' => 'Mobile wallet', 'hero' => '105405_464'],
        ['slug' => 'mens-wallets', 'name' => "Men's Wallets", 'short' => 'Bifold and card wallets with bold painted designs.', 'type' => 'Bifold wallet', 'hero' => '111604_712'],
        ['slug' => 'handle-clutches', 'name' => 'Handle Clutches', 'short' => 'Clutch wallets with a carry handle — a wallet and a small bag in one.', 'type' => 'Clutch', 'hero' => '112152_535'],
    ],
    'products' => [
        // ---- 4-in-1 Gift Sets
        ['slug' => 'voyager-ship-4-in-1-gift-set', 'name' => 'Voyager Ship 4-in-1 Gift Set', 'cat' => 'gift-sets', 'price' => 8500, 'photos' => ['113815_010', '113754_664'], 'flags' => ['featured', 'best', 'new'],
         'short' => 'A tall ship under full sail on the long wallet, with an anchor and compass on the matching card wallets and a key chain — presented in a gift box.'],
        ['slug' => 'heritage-dome-4-in-1-gift-set', 'name' => 'Heritage Dome 4-in-1 Gift Set', 'cat' => 'gift-sets', 'price' => 8500, 'photos' => ['113911_010', '113923_527', '113936_488'], 'flags' => ['featured', 'best'],
         'short' => 'Domed architecture and gardens painted across a long wallet, two card wallets and a key chain, in a presentation box.'],
        ['slug' => 'red-fox-4-in-1-gift-set', 'name' => 'Red Fox 4-in-1 Gift Set', 'cat' => 'gift-sets', 'price' => 8500, 'photos' => ['114000_385'], 'flags' => ['featured'],
         'short' => 'A watchful fox on warm tan — long wallet, two card wallets and a key chain in a gift box.'],
        ['slug' => 'vintage-locomotive-4-in-1-gift-set', 'name' => 'Vintage Locomotive 4-in-1 Gift Set', 'cat' => 'gift-sets', 'price' => 8500, 'photos' => ['114242_025', '114227_399'], 'flags' => ['featured', 'new'],
         'short' => 'A colourful steam locomotive on the long wallet, paired with railway-themed card wallets and a key chain.'],
        ['slug' => 'kingfisher-4-in-1-gift-set', 'name' => 'Kingfisher 4-in-1 Gift Set', 'cat' => 'gift-sets', 'price' => 8500, 'photos' => ['114411_110'], 'flags' => ['new'],
         'short' => 'Kingfishers and blossoms on black — a long wallet, two card wallets and a key chain in one box.'],
        ['slug' => 'hot-air-balloon-4-in-1-gift-set', 'name' => 'Hot Air Balloon 4-in-1 Gift Set', 'cat' => 'gift-sets', 'price' => 8500, 'photos' => ['114453_201'], 'flags' => ['new'],
         'short' => 'Bright hot-air balloons drifting across a long wallet and matching card wallets, with a key chain.'],
        ['slug' => 'classic-car-4-in-1-gift-set', 'name' => 'Classic Car 4-in-1 Gift Set', 'cat' => 'gift-sets', 'price' => 8500, 'photos' => ['114548_824', '114540_577'], 'flags' => ['featured', 'best'],
         'short' => 'A vintage motor car on the long wallet, with motoring motifs on the card wallets and key chain.'],
        // ---- Women's long wallets
        ['slug' => 'timeless-clock-long-wallet', 'name' => 'Timeless Clock Long Wallet', 'cat' => 'womens-long-wallets', 'price' => 4500, 'photos' => ['103930_334'], 'flags' => ['best'],
         'short' => 'A surreal melting clock painted on deep red, finished with a snap tab and a beaded fringe.'],
        ['slug' => 'toucan-paradise-long-wallet', 'name' => 'Toucan Paradise Long Wallet', 'cat' => 'womens-long-wallets', 'price' => 4500, 'photos' => ['104002_058'], 'flags' => ['featured', 'best'],
         'short' => 'A vivid toucan among tropical leaves on red, with a snap closure and beaded fringe.'],
        ['slug' => 'mountain-bridge-long-wallet', 'name' => 'Mountain Bridge Long Wallet', 'cat' => 'womens-long-wallets', 'price' => 4500, 'photos' => ['104019_337'], 'flags' => [],
         'short' => 'Snow-capped peaks and a stone bridge painted on red, with a beaded fringe.'],
        ['slug' => 'seaside-teacup-long-wallet', 'name' => 'Seaside Teacup Long Wallet', 'cat' => 'womens-long-wallets', 'price' => 4500, 'photos' => ['104219_147'], 'flags' => ['new'],
         'short' => 'A teacup spilling into a sea with a sailing boat — painted on tan, with a beaded tassel.'],
        ['slug' => 'butterfly-blossom-long-wallet', 'name' => 'Butterfly Blossom Long Wallet', 'cat' => 'womens-long-wallets', 'price' => 4500, 'photos' => ['104316_563'], 'flags' => ['new'],
         'short' => 'A butterfly unfolding into blossoms on tan, finished with a beaded tassel.'],
        ['slug' => 'golden-branch-long-wallet', 'name' => 'Golden Branch Long Wallet', 'cat' => 'womens-long-wallets', 'price' => 4750, 'photos' => ['104348_200'], 'flags' => [],
         'short' => 'Bird silhouettes on a branch against a shimmering gold sky, with a bell-charm fringe.'],
        ['slug' => 'golden-stag-long-wallet', 'name' => 'Golden Stag Long Wallet', 'cat' => 'womens-long-wallets', 'price' => 4750, 'photos' => ['104443_934'], 'flags' => ['featured'],
         'short' => 'A stag in gold shimmer on black, with a fringe of bell charms.'],
        ['slug' => 'mosaic-butterfly-long-wallet', 'name' => 'Mosaic Butterfly Long Wallet', 'cat' => 'womens-long-wallets', 'price' => 4750, 'photos' => ['112006_954'], 'flags' => [],
         'short' => 'A mosaic-style butterfly on a richly textured brown wallet, with a beaded tassel.'],
        // ---- Mobile wallets
        ['slug' => 'crimson-filigree-mobile-wallet', 'name' => 'Crimson Filigree Mobile Wallet', 'cat' => 'mobile-wallets', 'price' => 4950, 'photos' => ['103527_238'], 'flags' => ['featured'],
         'short' => 'A tall red wallet with a painted filigree corner and beaded edge, sized for your phone.'],
        ['slug' => 'sunflower-suede-mobile-wallet', 'name' => 'Sunflower Mobile Wallet', 'cat' => 'mobile-wallets', 'price' => 4950, 'photos' => ['104131_935'], 'flags' => ['new'],
         'short' => 'A bright sunflower on a soft brown tall wallet, finished with a beaded tassel.'],
        ['slug' => 'seahorse-mobile-wallet', 'name' => 'Seahorse Mobile Wallet', 'cat' => 'mobile-wallets', 'price' => 5250, 'photos' => ['105405_464', '105346_769'], 'flags' => ['best'],
         'short' => 'Golden seahorses and seaweed on dark brown, with a snap tab and detachable wrist strap.'],
        ['slug' => 'moonlit-muse-mobile-wallet', 'name' => 'Moonlit Muse Mobile Wallet', 'cat' => 'mobile-wallets', 'price' => 5250, 'photos' => ['105449_975'], 'flags' => ['featured', 'new'],
         'short' => 'A figure beneath a blue moon painted on black, with a wrist strap.'],
        // ---- Men's wallets
        ['slug' => 'floral-key-wallet', 'name' => 'Floral Key Wallet', 'cat' => 'mens-wallets', 'price' => 3500, 'photos' => ['110418_779'], 'flags' => [],
         'short' => 'A painted vintage key wrapped in flowers on a black wallet.'],
        ['slug' => 'golden-rooster-wallet', 'name' => 'Golden Rooster Wallet', 'cat' => 'mens-wallets', 'price' => 3500, 'photos' => ['110525_186'], 'flags' => ['new'],
         'short' => 'A proud rooster and climbing vines painted on rich tan.'],
        ['slug' => 'road-rider-bifold-wallet', 'name' => 'Road Rider Bifold Wallet', 'cat' => 'mens-wallets', 'price' => 3750, 'photos' => ['110618_501'], 'flags' => ['featured', 'best'],
         'short' => 'A classic motorcycle with a textured chain border on a black bifold.'],
        ['slug' => 'melody-bifold-wallet', 'name' => 'Melody Bifold Wallet', 'cat' => 'mens-wallets', 'price' => 3750, 'photos' => ['111604_712'], 'flags' => ['featured'],
         'short' => 'A violin and sheet music in a burst of colour — for the music lover.'],
        ['slug' => 'abstract-gaze-wallet', 'name' => 'Abstract Gaze Wallet', 'cat' => 'mens-wallets', 'price' => 3500, 'photos' => ['111639_102'], 'flags' => [],
         'short' => 'A modern abstract face in blue, gold and cream, with a snap flap.'],
        ['slug' => 'mushroom-garden-wallet', 'name' => 'Mushroom Garden Wallet', 'cat' => 'mens-wallets', 'price' => 3500, 'photos' => ['111754_127'], 'flags' => [],
         'short' => 'Raised mushroom and shell details on a deep maroon wallet.'],
        // ---- Handle clutches
        ['slug' => 'sunflower-fields-handle-clutch', 'name' => 'Sunflower Fields Handle Clutch', 'cat' => 'handle-clutches', 'price' => 5500, 'photos' => ['112152_535', '112143_597'], 'flags' => ['featured', 'best'],
         'short' => 'Sunflowers in full bloom across a dark brown clutch wallet with a carry handle.'],
        ['slug' => 'midnight-roses-handle-clutch', 'name' => 'Midnight Roses Handle Clutch', 'cat' => 'handle-clutches', 'price' => 5500, 'photos' => ['112206_811'], 'flags' => ['new'],
         'short' => 'Raised roses and gold vines on a black clutch wallet with a carry handle.'],
    ],
];
