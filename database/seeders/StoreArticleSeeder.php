<?php

namespace Database\Seeders;

use App\Modules\Organization\Models\Company;
use App\Modules\Store\Models\StoreArticle;
use App\Modules\Store\Support\Shop;
use Illuminate\Database\Seeder;
use Illuminate\Http\File;
use Illuminate\Support\Facades\Storage;

/**
 * Four guides for "From our journal" in each online shop, every one with a cover of its own from
 * database/seeders/journal.
 *
 * Safe to run again: an article is found by its title, keeps the text, date and visibility staff gave it, and gets the
 * cover from here back. Articles staff wrote are left alone.
 *
 *   php artisan db:seed --class=StoreArticleSeeder
 */
class StoreArticleSeeder extends Seeder
{
    /** Guides about fresh food, from before ANA Shop sold packaged goods only. */
    private const RETIRED = [
        Shop::GROCERY => ['How to Store Fruit and Vegetables So They Last', 'Five Quick Breakfasts for Busy Mornings', 'Getting the Most from Fresh Bread'],
    ];

    /** @param  string|null  $shop  only this one; all three when left out */
    public function run(?string $shop = null): void
    {
        foreach ($shop ? [$shop] : [Shop::FOOD, Shop::FURNITURE, Shop::GROCERY] as $key) {
            $company = Company::query()->where('code', Shop::companyCode($key))->first();
            if (! $company) {
                $this->command?->warn('No company with code '.Shop::companyCode($key).'. Run the main seeders first.');

                continue;
            }

            $added = $covers = 0;
            foreach ($this->articles($key) as $i => $row) {
                $article = StoreArticle::query()->where('company_id', $company->id)->where('title', $row['title'])->first();
                if (! $article) {
                    $article = new StoreArticle([
                        'title' => $row['title'], 'slug' => StoreArticle::uniqueSlug($company->id, $row['title']),
                        'category' => $row['category'], 'excerpt' => $row['excerpt'], 'body' => $row['body'],
                        'published_at' => now()->subDays(3 + $i * 9),
                    ]);
                    $article->company_id = $company->id;
                    $added++;
                }
                $covers += (int) $this->saveWithCover($article, database_path("seeders/journal/{$row['cover']}.jpg"));
            }

            StoreArticle::query()->where('company_id', $company->id)->whereIn('title', self::RETIRED[$key] ?? [])->update(['published_at' => null]);
            $this->command?->info("{$company->name}: {$added} articles added, {$covers} covers set.");
        }
    }

    /** True when the article got a new cover. */
    private function saveWithCover(StoreArticle $article, string $photo): bool
    {
        $disk = Storage::disk('public');
        $old = $article->cover_path;
        if ($old && $disk->exists($old) && md5($disk->get($old)) === md5_file($photo)) {
            return false;
        }
        $article->cover_path = $disk->putFile("store-content/{$article->company_id}", new File($photo));
        $article->save();
        if ($old) {
            $disk->delete($old);
        }

        return true;
    }

    /**
     * @return list<array{title: string, category: string, excerpt: string, cover: string, body: string}>
     */
    private function articles(string $shop): array
    {
        return match ($shop) {
            Shop::FOOD => $this->food(),
            Shop::FURNITURE => $this->furniture(),
            Shop::GROCERY => $this->grocery(),
        };
    }

    private function food(): array
    {
        return [
            [
                'title' => 'Better Fried Rice at Home', 'category' => 'Recipes', 'cover' => 'fried-rice',
                'excerpt' => 'Cold rice, a hot pan and small batches: the three habits that make the difference.',
                'body' => "Fried rice is a quick way to use what is already in the kitchen. A few habits keep the grains separate and full of flavour.\n\n## Start with cold rice\nRice cooked the day before is drier, so it fries instead of steaming. Cool cooked rice quickly, keep it in the fridge and use it within a day or two.\n\n## Get everything ready first\nChop the garlic, shallots and vegetables before you turn on the stove. The cooking itself takes about five minutes.\n\n## Hot pan, small batches\nTwo serves at a time is enough for a home stove. A crowded pan cools down and the rice turns soft.\n\n## Season at the end\n- A little soy sauce or kecap manis around the edge of the pan\n- Ground white pepper\n- A fried egg on top\n\n## Finish with crunch\nScatter crispy fried shallots over the bowl and serve crackers on the side.",
            ],
            [
                'title' => 'White or Black Pepper: Which One to Use', 'category' => 'Guide', 'cover' => 'pepper-guide',
                'excerpt' => 'They come from the same plant but taste different. Here is where each one works best.',
                'body' => "Black and white pepper are the berries of the same plant, picked and handled in different ways.\n\n## Black pepper\nThe berries are dried with their skin on. The flavour is bold and fragrant, good on grilled meat, eggs, salads and pasta.\n\n## White pepper\nThe skin is taken off, which leaves a sharper, earthier heat. It suits soups, stir-fries, fried rice and pale sauces where black specks would show.\n\n## Whole or ground\nWhole peppercorns keep their aroma much longer. Grind them as you need them, and add ground pepper near the end of cooking.\n\n## Keeping it fresh\nStore pepper in a closed jar away from heat, light and steam. A shelf right above the stove is the worst place for it.",
            ],
            [
                'title' => 'Six Ways to Use Crispy Fried Shallots', 'category' => 'Ideas', 'cover' => 'fried-shallots',
                'excerpt' => 'One jar, a lot of dinners: easy places to add a savoury crunch.',
                'body' => "Crispy fried shallots add crunch and a gentle sweetness without any extra cooking. Add them just before serving so they stay crisp.\n\n## 1. On soup\nSpoon them over chicken soup, laksa or noodle soup.\n\n## 2. On rice\nPlain rice, fried rice and coconut rice all get better with a handful.\n\n## 3. In salads\nUse them in place of croutons on a cucumber or green bean salad.\n\n## 4. With eggs\nScatter over an omelette or scrambled eggs.\n\n## 5. In sandwiches and burgers\nThey give the crunch of fried onions with none of the work.\n\n## 6. On roast vegetables\nFinish pumpkin, potatoes or beans with shallots and a little salt.\n\n## Keep them crisp\nClose the pack or jar tightly after use and keep it somewhere cool and dry.",
            ],
            [
                'title' => 'How to Build a Snack Board for a Crowd', 'category' => 'Ideas', 'cover' => 'snack-board',
                'excerpt' => 'Crackers, chips, dips and something fresh: a simple plan for an easy table to share.',
                'body' => "A snack board looks generous and takes very little cooking. Plan it around contrast.\n\n## Start with the crunch\nChoose two or three kinds, such as fish crackers, potato chips and plain crackers. Put them out last so they stay crisp.\n\n## Add dips\nOne creamy and one spicy covers most tastes. Sweet chilli sauce, sambal mayonnaise and yoghurt with herbs all work with crackers.\n\n## Something fresh\nCucumber, carrot, cherry tomatoes and fruit balance the salt.\n\n## How much to buy\nIf the board is a snack before dinner, a couple of handfuls of crackers and chips for each guest is plenty. Keep spare packs unopened so nothing goes stale.\n\n## Think about allergies\nCheck the allergen line on each pack, keep fish, nut and gluten foods on separate plates, and label them for your guests.",
            ],
        ];
    }

    private function furniture(): array
    {
        return [
            [
                'title' => 'How to Choose the Right Sofa Size', 'category' => 'Buying guide', 'cover' => 'sofa-size',
                'excerpt' => 'Measure twice, buy once: a simple way to find a sofa that fits your room, your doorways and the way you sit.',
                'body' => "A sofa is the piece you use most, so it is worth ten minutes with a tape measure before you fall for one.\n\n## Measure the room\nMark the sofa's footprint on the floor with masking tape. Leave about 75 to 90 cm to walk past it, and 40 to 50 cm between the sofa and a coffee table so knees and cups both fit.\n\n## Measure the way in\nCheck the width of every door, hallway and turn on the way to the room. Compare them with the sofa's depth and height, not only its width: most sofas go through a door on their side.\n\n## Think about how you sit\n- Seat depth of 55 cm or more suits lounging and tucking your feet up.\n- A shallower seat and firmer cushions are easier for getting up and down.\n- Count the people who sit there every evening, not the number at Christmas.\n\nOur product pages list width, height and depth for every sofa. If you are unsure, send us your measurements and we will help you choose.",
            ],
            [
                'title' => 'Caring for Timber Furniture', 'category' => 'Care', 'cover' => 'timber-care',
                'excerpt' => 'A few easy habits keep timber tables, chairs and cabinets looking good for years.',
                'body' => "Timber is a natural material. It moves a little with the seasons and it rewards a bit of care.\n\n## Everyday cleaning\nDust with a soft, dry cloth. For marks, use a cloth just damp with water and a drop of mild soap, then dry straight away. Avoid sprays with silicone or ammonia.\n\n## Heat, water and sun\n- Use coasters and placemats for hot dishes and glasses.\n- Wipe up spills quickly so they do not leave rings.\n- Keep pieces out of strong direct sun, which fades and dries the finish.\n- Leave some space from heaters and air-conditioning vents.\n\n## Now and then\nOiled finishes like a fresh coat of the same oil once or twice a year. Lacquered finishes only need cleaning. Check screws and bolts on chairs and tables every few months and tighten them gently.",
            ],
            [
                'title' => 'Five Ways to Make a Small Living Room Feel Bigger', 'category' => 'Ideas', 'cover' => 'small-living-room',
                'excerpt' => 'Light colours, raised legs and storage on the wall: small changes that make a compact room feel open.',
                'body' => "You do not need more square metres to make a room feel roomier. These ideas work in apartments and small houses alike.\n\n## 1. Choose furniture on legs\nSofas, chairs and cabinets on slim legs show more floor, and the eye reads more floor as more space.\n\n## 2. Go up the wall\nFloating shelves and wall cabinets keep things off the floor. Hang them a little higher to draw the eye up.\n\n## 3. Keep a light palette\nLight walls and a pale rug bounce light around. Add colour with cushions and a throw that are easy to change.\n\n## 4. Pick pieces that do two jobs\nA coffee table with a shelf, a bed with storage underneath or nesting side tables earn their place.\n\n## 5. Leave clear paths\nKeep the walkway from the door to the window free. A room you can move through easily feels bigger.",
            ],
            [
                'title' => 'Choosing a Bed Frame and Mattress Size', 'category' => 'Buying guide', 'cover' => 'bed-size',
                'excerpt' => 'Single, double, queen or king: what the standard Australian sizes are and how to choose between them.',
                'body' => "Bed frames are made to fit standard mattress sizes, so start with the mattress.\n\n## Standard Australian mattress sizes\n- Single: 92 × 188 cm\n- King single: 107 × 203 cm\n- Double: 138 × 188 cm\n- Queen: 153 × 203 cm\n- King: 183 × 203 cm\n\n## Which size suits you\nA queen suits most couples and fits most main bedrooms. Choose a king if you share with a restless sleeper or children who visit in the morning. A king single gives a growing teenager more length than a single.\n\n## Leave room around the bed\nAim for about 60 cm on each side and at the foot to make the bed and open drawers. Remember that the frame is larger than the mattress: our product pages list the frame's own width and length.",
            ],
        ];
    }

    private function grocery(): array
    {
        return [
            [
                'title' => 'How to Store Rice, Flour and Sugar', 'category' => 'Tips', 'cover' => 'store-staples',
                'excerpt' => 'Keep pantry staples dry, fresh and free of insects with a few simple habits.',
                'body' => "Dry staples keep for months when air, heat and moisture stay out.\n\n## Use airtight containers\nMove rice, flour and sugar out of opened bags and into containers with a tight lid. Write the best-before date on the lid.\n\n## Cool, dark and dry\nA cupboard away from the stove is best. Keep containers off the floor.\n\n## Keep insects out\nFreeze new flour or rice for three to four days before storing it if weevils have been a problem. Wipe shelves clean before you refill.\n\n## First in, first out\nPut new packets at the back and use the older ones first.\n\n## If sugar goes hard\nBreak it up with a fork, or leave a slice of bread in the container overnight to soften brown sugar.",
            ],
            [
                'title' => 'A Simple Weekly Pantry Checklist', 'category' => 'Guide', 'cover' => 'pantry-checklist',
                'excerpt' => 'Keep these staples on hand and a quick dinner is never far away.',
                'body' => "A well-stocked pantry saves trips to the shop and makes weeknight cooking easier.\n\n## The basics\n- Rice, noodles and pasta\n- Plain flour and sugar\n- Cooking oil\n- Tinned tuna, chickpeas and corn\n- Coconut milk\n- Salt, chilli sauce and a few favourite spices\n\n## For breakfast\nMuesli, honey, tea and coffee cover most mornings.\n\n## Check before you shop\nLook at best-before dates and move older items to the front. Write a list from what is running low, and shop the list.\n\n## Store well\nKeep opened flour, rice and nuts in airtight containers in a cool, dry spot.",
            ],
            [
                'title' => 'Five Ways to Make Instant Noodles a Meal', 'category' => 'Recipes', 'cover' => 'instant-noodles',
                'excerpt' => 'A packet of noodles, ten minutes and a few things from the cupboard.',
                'body' => "Instant noodles are a good start. These small additions turn them into dinner.\n\n## 1. Add an egg\nCrack it into the simmering broth for the last two minutes, or top the bowl with a boiled egg.\n\n## 2. Coconut curry\nReplace half the water with coconut milk and stir in a teaspoon of curry powder.\n\n## 3. Tuna and corn\nDrain a tin of each and warm them through with the noodles.\n\n## 4. Stir-fried\nCook the noodles a minute less than the packet says, drain, then fry them with oil, chilli sauce and any vegetables you have.\n\n## 5. Go easy on the salt\nUse half the seasoning sachet and add garlic, chilli or a squeeze of lemon for flavour.",
            ],
            [
                'title' => 'A 20-Minute Kitchen Clean', 'category' => 'Tips', 'cover' => 'kitchen-clean',
                'excerpt' => 'A quick routine, in the right order, with supplies you already have.',
                'body' => "Work from top to bottom so crumbs land where you haven't cleaned yet.\n\n## Minutes 1 to 5: clear\nPut things away, stack the dishes and fill the sink with hot, soapy water.\n\n## Minutes 5 to 12: benches and stove\nSpray all-purpose cleaner and leave it for a minute while you wash up. Wipe with a microfibre cloth, then a dry one.\n\n## Minutes 12 to 16: sink and taps\nScrub with the rough side of a sponge, rinse and dry the taps so they don't spot.\n\n## Minutes 16 to 20: floor\nSweep towards the door and finish with a damp mop.\n\n## Stay safe\nRead the label, open a window, and never mix cleaning products, above all bleach with anything else.",
            ],
        ];
    }
}
