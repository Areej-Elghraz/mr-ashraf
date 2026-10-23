<?php

namespace Database\Seeders\Dev;

use App\Http\Requests\Category\StoreCategoryRequest;
use App\Http\Requests\PlatformContent\AboutRequest;
use App\Http\Requests\PlatformContent\StoreFaqRequest;
use App\Http\Requests\PlatformContent\UpdateAppLinkRequest;
use App\Http\Requests\PlatformContent\UpdateContactInformationRequest;
use App\Http\Requests\PlatformContent\UpdateHeroRequest;
use App\Http\Requests\PlatformContent\UpdateSocialLinkRequest;
use App\Http\Requests\Product\StoreProductRequest;
use App\Http\Requests\Supplier\StoreSupplierRequest;
use App\Models\About;
use App\Models\AppLink;
use App\Models\Category;
use App\Models\ContactInformation;
use App\Models\Faq;
use App\Models\Governorate;
use App\Models\Hero;
use App\Models\Product;
use App\Models\SocialLink;
use App\Models\Supplier;
use App\Services\CategoryService;
use App\Services\ProductService;
use App\Services\SupplierService;
use App\Support\ImageStorage;
use Illuminate\Database\Seeder;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Development / Postman test data — NEVER part of DatabaseSeeder and refused in production.
 *
 *   php artisan db:seed --class="Database\Seeders\Dev\DevDataSeeder"
 *
 * Every record is created like the Admin API creates it: the payload is validated by the real
 * Form Request and written by the same service method the admin controller calls (lifecycle,
 * provenance, visibility inheritance and notification recording all apply). Names start with
 * the marker "[تجريبي]". Re-running is idempotent: an existing record with the same name (also
 * soft-deleted) is left untouched, and lifecycle steps run only for records created in this run.
 * The users table and tokens are never read for writing; platform content (About, Hero, contact,
 * social / app links) is filled only where it is still empty. No mail, push or Cloudflare call.
 */
class DevDataSeeder extends Seeder
{
    public const MARK = '[تجريبي]';

    private DevImages $images;

    private int $imageSeed = 0;

    /** @var array<string, int> */
    private array $created = ['categories' => 0, 'suppliers' => 0, 'products' => 0, 'faqs' => 0, 'platform' => 0];

    /** @var array<string, int> */
    private array $skipped = ['categories' => 0, 'suppliers' => 0, 'products' => 0, 'faqs' => 0];

    public function __construct(
        private readonly CategoryService $categories,
        private readonly SupplierService $suppliers,
        private readonly ProductService $products,
    ) {
        $this->images = new DevImages;
    }

    public function run(): void
    {
        if (app()->environment('production')) {
            throw new RuntimeException('DevDataSeeder refuses to run in the production environment.');
        }
        // Belt and braces: nothing in this seeder may push or render, whatever .env says.
        config(['services.fcm.enabled' => false]);

        $this->say('Target: '.config('database.default').' / '.(string) DB::connection()->getDatabaseName().' (APP_ENV='.app()->environment().')');

        $cat = $this->seedCategories();
        $sup = $this->seedSuppliers();
        $this->seedProducts($cat, $sup);
        $this->seedLifecycle($cat, $sup);
        $this->seedPlatformContent();

        $this->say('Created: '.json_encode($this->created).' · already present (skipped): '.json_encode($this->skipped));
    }

    // ------------------------------------------------------------------ categories

    /** @return array<string, Category> keyed by short key */
    private function seedCategories(): array
    {
        $parents = [
            'bedrooms' => 'غرف نوم', 'kitchens' => 'مطابخ', 'living' => 'أنتريهات', 'dining' => 'سفرة',
            'offices' => 'مكاتب', 'kids' => 'أطفال', 'decor' => 'ديكور',
        ];
        $children = [
            'wardrobes' => ['bedrooms', 'دواليب'], 'beds' => ['bedrooms', 'سراير'], 'dressers' => ['bedrooms', 'تسريحات'],
            'wood_kitchens' => ['kitchens', 'مطابخ خشب'], 'alu_kitchens' => ['kitchens', 'ألوميتال'],
            'sofas' => ['living', 'كنب'], 'armchairs' => ['living', 'فوتيهات'],
            'kids_beds' => ['kids', 'سراير أطفال'], 'shelves' => ['bedrooms', 'رفوف'],
        ];

        $out = [];
        foreach ($parents as $key => $name) {
            $out[$key] = $this->category($name, null, true);
        }
        foreach ($children as $key => [$parent, $name]) {
            $out[$key] = $this->category($name, $out[$parent], false);
        }

        return $out;
    }

    private function category(string $name, ?Category $parent, bool $withImage): Category
    {
        $full = self::MARK.' '.$name;
        if ($existing = Category::withTrashed()->where('name', $full)->first()) {
            $this->skipped['categories']++;

            return $existing;
        }

        $data = ['name' => $full];
        $files = [];
        if ($parent !== null) {
            $data['parent_id'] = (string) $parent->id;
        } else {
            $files['image'] = $this->images->categoryImage(++$this->imageSeed, $name, 'DEV · PARENT CATEGORY');
        }
        if ($parent !== null && $withImage) {
            $files['image'] = $this->images->categoryImage(++$this->imageSeed, $name, 'DEV · CHILD CATEGORY');
        }

        $request = $this->validate(StoreCategoryRequest::class, $data, $files);
        $category = $this->categories->createCategory($request->validated(), $request->file('image'));
        $category->wasRecentlyCreated = true;
        $this->created['categories']++;

        return $category;
    }

    // ------------------------------------------------------------------ suppliers

    /** @return array<string, Supplier> */
    private function seedSuppliers(): array
    {
        $defs = [
            // key => [name, manager, description, phone, verified]
            'nour' => ['معرض النور للأثاث', 'أحمد السيد', 'معرض أثاث منزلي بدمياط من 2009، غرف نوم ومطابخ خشب زان وأرو بتشطيب عالي.', '01000001001', true],
            'damietta' => ['دمياط هاوس', 'محمود عبد الرحمن', 'تصنيع وتوريد أثاث دمياطي، أنتريهات وسفرة بخامات مضمونة وتوصيل لكل المحافظات.', '01100001002', false],
            'amal' => ['معرض الأمل', 'سارة إبراهيم', 'أثاث مودرن بأسعار مناسبة للشقق الجديدة، تفصيل حسب المقاس.', '01200001003', false],
            'rowad' => ['الرواد للأثاث', 'كريم فتحي', 'مصنع أثاث كلاسيك ونيو كلاسيك، دهانات أوتوماتيك وخشب طبيعي.', '01500001004', true],
            'fakhama' => ['معرض الفخامة', 'هاني مصطفى', 'أثاث فاخر وقطع مستوردة — المورد ده مخفي للاختبار.', '01000001005', false],
            'old' => ['معرض قديم', 'عادل حسن', 'مورد اتحذف (soft delete) عشان تجربة السلة والاستعادة.', '01100001006', false],
        ];

        $out = [];
        foreach ($defs as $key => [$name, $manager, $description, $phone, $verified]) {
            $full = self::MARK.' '.$name;
            if ($existing = Supplier::withTrashed()->where('name', $full)->first()) {
                $this->skipped['suppliers']++;
                $out[$key] = $existing;

                continue;
            }
            $request = $this->validate(StoreSupplierRequest::class, [
                'name' => $full, 'manager' => $manager, 'description' => $description,
                'phone' => $phone, 'whatsapp' => $phone, 'is_verified' => $verified ? '1' : '0',
            ], [
                'logo' => $this->images->logo(++$this->imageSeed, $name, 'DEV · LOGO · '.$key),
                'cover' => $this->images->cover(++$this->imageSeed, 'غلاف '.$name, 'DEV · COVER · '.$key),
                'catalog_cover' => $this->images->catalogCover(++$this->imageSeed, 'كتالوج '.$name, 'DEV · SUPPLIER CATALOG COVER · '.$key),
            ]);
            $supplier = $this->suppliers->createSupplier($request->validated(), $request->file('logo'), $request->file('cover'), $request->file('catalog_cover'));
            $supplier->wasRecentlyCreated = true;
            $out[$key] = $supplier;
            $this->created['suppliers']++;
        }

        return $out;
    }

    // ------------------------------------------------------------------ products

    /**
     * @param  array<string, Category>  $cat
     * @param  array<string, Supplier>  $sup
     */
    private function seedProducts(array $cat, array $sup): void
    {
        $governorates = Governorate::query()->orderBy('id')->pluck('id')->all();
        $now = now();
        $iso = fn ($t) => $t->copy()->utc()->format('Y-m-d\TH:i:s\Z');
        $featuredNow = ['featured_from' => $iso($now->copy()->subDay()), 'featured_until' => $iso($now->copy()->addDays(10))];
        $featuredFuture = ['featured_from' => $iso($now->copy()->addDays(5)), 'featured_until' => $iso($now->copy()->addDays(12))];
        $featuredPast = ['featured_from' => $iso($now->copy()->subDays(20)), 'featured_until' => $iso($now->copy()->subDays(10))];
        $someAreas = array_slice($governorates, 0, 5);

        // [supplier, category, name, price, extras, images, ageDays]
        $plan = [
            // معرض النور — catalog ELIGIBLE (10 visible products, every Parent has a catalog cover).
            ['nour', 'wardrobes', 'دولاب زان 4 ضلفة', 18500, $featuredNow + ['delivery' => $someAreas], 3, 40],
            ['nour', 'wardrobes', 'دولاب أبيض جرار', 14200, ['delivery' => $governorates], 2, 25],
            ['nour', 'beds', 'سرير كابيتونيه 180', 9500, $featuredNow, 2, 0],
            ['nour', 'beds', 'سرير خشب أرو', 11800, [], 1, 60],
            ['nour', 'dressers', 'تسريحة بمراية', 6400, $featuredFuture, 2, 15],
            ['nour', 'bedrooms', 'غرفة نوم كاملة مودرن', 65000, ['delivery' => $someAreas], 4, 90],
            ['nour', 'wood_kitchens', 'مطبخ خشب أرو', 48000, $featuredPast, 3, 120],
            ['nour', 'wood_kitchens', 'مطبخ خشب زان كلاسيك', 52000, [], 2, 1],
            ['nour', 'alu_kitchens', 'مطبخ ألوميتال أبيض', 28000, ['delivery' => $governorates], 2, 35],
            ['nour', 'kitchens', 'وحدة تخزين مطبخ', 7300, [], 1, 2],
            // دمياط هاوس — catalog ELIGIBLE at the minimum (exactly 8 visible products).
            ['damietta', 'sofas', 'كنبة 3 مقاعد كتان', 13500, $featuredNow, 2, 10],
            ['damietta', 'sofas', 'كنبة سرير', 9900, [], 1, 45],
            ['damietta', 'armchairs', 'فوتيه هزاز', 4200, [], 1, 2],
            ['damietta', 'armchairs', 'فوتيه قطيفة', 3800, [], 1, 70],
            ['damietta', 'living', 'أنتريه مودرن 7 قطع', 39000, ['delivery' => $governorates], 3, 30],
            ['damietta', 'dining', 'سفرة 8 كراسي', 42000, [], 3, 20],
            ['damietta', 'dining', 'ترابيزة سفرة رخام', 17500, [], 2, 5],
            ['damietta', 'dining', 'نيش سفرة', 15800, ['cancel' => true] + $featuredNow, 2, 50],
            // معرض الأمل — NOT eligible: only 5 products (minimum 8).
            ['amal', 'beds', 'سرير حديد مودرن', 5200, [], 1, 8],
            ['amal', 'wardrobes', 'دولاب 3 ضلفة', 7900, [], 1, 16],
            ['amal', 'sofas', 'كنبة ركنة', 16500, [], 2, 3],
            ['amal', 'dining', 'سفرة 6 كراسي', 21000, [], 2, 100],
            ['amal', 'alu_kitchens', 'مطبخ ألوميتال رمادي', 24500, [], 1, 1],
            // الرواد — NOT eligible: 9 products but 4 hidden => 5 publicly eligible.
            ['rowad', 'bedrooms', 'غرفة نوم كلاسيك', 72000, [], 3, 33],
            ['rowad', 'beds', 'سرير كلاسيك محفور', 15600, [], 2, 12],
            ['rowad', 'dressers', 'تسريحة كلاسيك', 8800, [], 1, 6],
            ['rowad', 'living', 'صالون كلاسيك', 54000, [], 2, 75],
            ['rowad', 'dining', 'سفرة كلاسيك', 61000, [], 2, 28],
            ['rowad', 'armchairs', 'فوتيه كلاسيك', 6900, ['hidden' => true], 1, 9],
            ['rowad', 'sofas', 'كنبة كلاسيك', 18000, ['hidden' => true], 1, 14],
            ['rowad', 'wardrobes', 'دولاب كلاسيك', 23000, ['hidden' => true], 2, 22],
            ['rowad', 'wood_kitchens', 'مطبخ كلاسيك', 58000, ['hidden' => true], 2, 44],
            // معرض الفخامة — hidden supplier (catalog 404, products not public).
            ['fakhama', 'living', 'صالون مستورد', 98000, [], 2, 18],
            ['fakhama', 'bedrooms', 'غرفة نوم مستوردة', 120000, [], 2, 26],
            ['fakhama', 'dining', 'سفرة مستوردة', 87000, [], 1, 4],
            // معرض قديم — soft-deleted with the supplier (cascade) => trash / restore / force.
            ['old', 'sofas', 'كنبة قديمة', 4500, [], 1, 200],
            ['old', 'dining', 'ترابيزة قديمة', 2900, [], 1, 180],
            // On a hidden Parent (ديكور): stays hidden publicly by inheritance.
            ['amal', 'decor', 'برواز حائط', 950, [], 1, 7],
            // A single self-deleted product of معرض النور (in the product trash).
            ['nour', 'dressers', 'كومودينو محذوف', 2100, ['delete' => true], 1, 11],
        ];

        foreach ($plan as $i => [$s, $c, $name, $price, $extra, $imageCount, $ageDays]) {
            $full = self::MARK.' '.$name;
            if (Product::withTrashed()->where('name', $full)->exists()) {
                $this->skipped['products']++;

                continue;
            }

            $data = [
                'name' => $full, 'price' => (string) $price,
                'supplier_id' => (string) $sup[$s]->id, 'category_id' => (string) $cat[$c]->id,
                'description' => 'منتج تجريبي للاختبار — '.$name.'، تشطيب ممتاز وضمان سنة.',
                'base_material' => ['خشب زان', 'خشب أرو', 'MDF مستورد', 'كونتر', 'معدن'][$i % 5],
                'color' => ['بيج / بني', 'أبيض / ذهبي', 'رمادي', 'جوزي', 'أوف وايت'][$i % 5],
                'size' => ['180×200 سم', '220×60 سم', 'حسب المقاس', '90×45 سم'][$i % 4],
                'style_pattern' => ['مودرن', 'كلاسيك', 'نيو كلاسيك'][$i % 3],
                'style_pattern_visible' => $i % 4 === 0 ? '0' : '1',
                'pieces_count' => ['قطعة واحدة', '3 قطع', '7 قطع'][$i % 3],
                'manufacturing_origin_country' => $s === 'fakhama' ? 'إيطاليا' : 'مصر',
            ];
            if (isset($extra['delivery'])) {
                $data['delivery_available'] = '1';
                $data['delivery_from_days'] = (string) (2 + $i % 3);
                $data['delivery_to_days'] = (string) (5 + $i % 5);
                $data['delivery_areas'] = array_map('strval', $extra['delivery']);
            } else {
                $data['delivery_available'] = '0';
            }
            foreach (['featured_from', 'featured_until'] as $f) {
                if (isset($extra[$f])) {
                    $data[$f] = $extra[$f];
                }
            }
            // images[i][file] + images[i][is_primary], exactly one primary (multipart shape).
            $files = ['images' => []];
            for ($n = 0; $n < $imageCount; $n++) {
                $data['images'][$n] = ['is_primary' => $n === 0 ? '1' : '0'];
                $files['images'][$n] = ['file' => $this->images->productPhoto(++$this->imageSeed, $name, 'DEV · P'.($i + 1).' · '.($n === 0 ? 'PRIMARY' : 'GALLERY '.($n + 1)))];
            }

            $request = $this->validate(StoreProductRequest::class, $data, $files);
            $product = $this->products->createProduct($request->validated());
            $this->created['products']++;

            if ($ageDays > 0) {
                // Older catalogue entries (no longer "New"): the creation time is moved back the
                // way an old row would look; New is derived from new_started_at.
                $at = now()->subDays($ageDays);
                Product::withoutTimestamps(fn () => Product::query()->whereKey($product->id)->update(['created_at' => $at, 'updated_at' => $at, 'new_started_at' => $at]));
            }
            if (! empty($extra['cancel'])) {
                $this->products->cancelFeatured($product->fresh());
            }
            if (! empty($extra['hidden'])) {
                $this->products->hideProduct($product->fresh());
            }
            if (! empty($extra['delete'])) {
                $this->products->softDeleteProduct($product->fresh());
            }
        }
    }

    // ------------------------------------------------------------------ lifecycle (created-in-this-run only)

    /**
     * @param  array<string, Category>  $cat
     * @param  array<string, Supplier>  $sup
     */
    private function seedLifecycle(array $cat, array $sup): void
    {
        if ($sup['fakhama']->wasRecentlyCreated) {
            $this->suppliers->hideSupplier($sup['fakhama']->fresh());
        }
        if ($sup['old']->wasRecentlyCreated) {
            $this->suppliers->softDeleteSupplier($sup['old']->fresh());
        }
        if ($cat['decor']->wasRecentlyCreated) {
            $this->categories->hideCategory($cat['decor']->fresh());
        }
        if ($cat['shelves']->wasRecentlyCreated) {
            // Case B of the category trash: a Child deleted by itself while its Parent is active.
            $this->categories->softDeleteCategory($cat['shelves']->fresh());
        }
    }

    // ------------------------------------------------------------------ platform content (only when empty)

    private function seedPlatformContent(): void
    {
        $about = About::query()->first();
        if ($about === null || ($about->name === null && $about->image === null)) {
            $request = $this->validate(AboutRequest::class, [
                'name' => 'م. أشرف', 'bio' => 'منصة MR Ashraf بتجمع أفضل معارض الأثاث في دمياط في مكان واحد (بيانات تجريبية).', 'experience_start_year' => '2008',
            ], ['image' => $this->images->cover(++$this->imageSeed, 'عن المنصة', 'DEV · ABOUT')]);
            $values = $request->only(['name', 'bio', 'experience_start_year']);
            $values['image'] = ImageStorage::store($request->file('image'), ImageStorage::ABOUT);
            About::firstOrCreate([])->update($values);
            $this->created['platform']++;
        }

        $hero = Hero::current();
        if ($hero === null || ! $hero->isConfigured()) {
            $request = $this->validate(UpdateHeroRequest::class, [
                'title' => 'أثاث دمياطي لبيتك', 'description' => 'اكتشف أحدث تشكيلات الأثاث من أفضل المعارض (تجريبي)',
            ], ['image' => $this->images->cover(++$this->imageSeed, 'الواجهة الرئيسية', 'DEV · HERO')]);
            $values = $request->safe()->only(['title', 'description']);
            $values['image'] = ImageStorage::store($request->file('image'), ImageStorage::HEROES);
            $row = Hero::query()->find(Hero::SINGLETON_ID) ?? tap(new Hero, fn ($h) => $h->id = Hero::SINGLETON_ID);
            $row->fill($values)->save();
            $this->created['platform']++;
        }

        $contact = ContactInformation::query()->first();
        if ($contact === null || ($contact->phone === null && $contact->whatsapp === null && $contact->email === null && $contact->location === null)) {
            $request = $this->validate(UpdateContactInformationRequest::class, [
                'phone' => '01000000100', 'whatsapp' => '01000000100', 'email' => 'info@mr-ashraf.test', 'location' => 'مصر، دمياط، السنانية',
            ]);
            ContactInformation::firstOrCreate([])->update($request->validated());
            $this->created['platform']++;
        }

        $socialUrls = ['facebook' => 'https://www.facebook.com/mrashraf.test', 'x' => 'https://x.com/mrashraf_test', 'instagram' => 'https://www.instagram.com/mrashraf.test'];
        foreach (SocialLink::query()->whereNull('url')->get() as $link) {
            if (isset($socialUrls[$link->platform])) {
                $link->update($this->validate(UpdateSocialLinkRequest::class, ['url' => $socialUrls[$link->platform], 'is_visible' => $link->platform === 'x' ? '0' : '1'])->validated());
                $this->created['platform']++;
            }
        }
        $appUrls = ['android' => 'https://play.google.com/store/apps/details?id=com.mrashraf.test', 'ios' => 'https://apps.apple.com/app/id0000000000'];
        foreach (AppLink::query()->whereNull('url')->get() as $link) {
            if (isset($appUrls[$link->platform])) {
                $link->update($this->validate(UpdateAppLinkRequest::class, ['url' => $appUrls[$link->platform], 'is_visible' => '1'])->validated());
                $this->created['platform']++;
            }
        }

        $faqs = [
            ['هل يوجد توصيل لكل المحافظات؟', 'التوصيل حسب كل منتج؛ تفاصيل المناطق ومدة التوصيل موجودة في صفحة المنتج.', true],
            ['هل ممكن أطلب مقاس مخصوص؟', 'أغلب المعارض بتقبل التفصيل؛ تواصل مع المورد من صفحته.', true],
            ['إزاي أعرف إن المورد موثّق؟', 'الموردين الموثّقين عليهم علامة التوثيق في صفحتهم.', true],
            ['سؤال مخفي للاختبار', 'السؤال ده مخفي ومش بيظهر للزوار.', false],
        ];
        foreach ($faqs as [$question, $answer, $visible]) {
            $full = self::MARK.' '.$question;
            if (Faq::query()->where('question', $full)->exists()) {
                $this->skipped['faqs']++;

                continue;
            }
            Faq::create($this->validate(StoreFaqRequest::class, ['question' => $full, 'answer' => $answer, 'is_visible' => $visible ? '1' : '0'])->validated());
            $this->created['faqs']++;
        }
    }

    // ------------------------------------------------------------------ helpers

    /**
     * Validates exactly like an API request: the real Form Request (prepareForValidation,
     * rules, messages); a ValidationException stops the seeder.
     *
     * @template T of FormRequest
     *
     * @param  class-string<T>  $class
     * @return T
     */
    private function validate(string $class, array $data, array $files = []): FormRequest
    {
        /** @var FormRequest $request */
        $request = $class::create('/', 'POST', $data, [], $files, ['HTTP_ACCEPT' => 'application/json']);
        $request->setContainer(app())->setRedirector(app('redirect'));
        $request->validateResolved();

        return $request;
    }

    private function say(string $line): void
    {
        $this->command?->getOutput()->writeln('  <info>DevDataSeeder</info> '.$line);
    }
}
