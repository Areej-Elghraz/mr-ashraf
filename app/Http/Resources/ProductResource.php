<?php

namespace App\Http\Resources;

use App\Models\Product;
use App\Support\DeliveryPeriod;
use App\Support\ProductPrice;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use LogicException;

class ProductResource extends JsonResource
{
    public static function formatCollectionData($products, ?int $featuredReferenceTime = null): array
    {
        $resourceCollection = self::collection($products);

        $data = $resourceCollection->response()->getData(true);

        // Items always come from resolve(): the JSON round trip above decodes empty objects
        // (e.g. `specifications: {}`) into `[]`. Only paginator meta/links are taken from it.
        $data = isset($data['data'])
            ? ['data' => $resourceCollection->resolve()] + $data
            : ['data' => $resourceCollection->resolve()];

        $data['meta'] = $data['meta'] ?? [];

        if ($featuredReferenceTime !== null) {
            $data['meta']['featured_reference_time'] = $featuredReferenceTime;
        }

        return $data;
    }

    public function toArray(Request $request): array
    {
        $specifications = [];

        // Build output depending on context (Admin vs Public)
        $isAdmin = $request->routeIs('admin.*') || $request->is('api/v1/admin/*');

        if ($isAdmin) {
            $specifications['base_material'] = ['value' => $this->base_material, 'visible' => (bool) $this->base_material_visible];
            $specifications['color'] = ['value' => $this->color, 'visible' => (bool) $this->color_visible];
            $specifications['size'] = ['value' => $this->size, 'visible' => (bool) $this->size_visible];
            $specifications['style_pattern'] = ['value' => $this->style_pattern, 'visible' => (bool) $this->style_pattern_visible];
            $specifications['pieces_count'] = ['value' => $this->pieces_count, 'visible' => (bool) $this->pieces_count_visible];
            $specifications['manufacturing_origin_country'] = ['value' => $this->manufacturing_origin_country, 'visible' => (bool) $this->manufacturing_origin_country_visible];
        } else {
            if ($this->base_material !== null && $this->base_material_visible) {
                $specifications['base_material'] = $this->base_material;
            }

            if ($this->color !== null && $this->color_visible) {
                $specifications['color'] = $this->color;
            }

            if ($this->size !== null && $this->size_visible) {
                $specifications['size'] = $this->size;
            }

            if ($this->style_pattern !== null && $this->style_pattern_visible) {
                $specifications['style_pattern'] = $this->style_pattern;
            }

            if ($this->pieces_count !== null && $this->pieces_count_visible) {
                $specifications['pieces_count'] = $this->pieces_count;
            }

            if ($this->manufacturing_origin_country !== null && $this->manufacturing_origin_country_visible) {
                $specifications['manufacturing_origin_country'] = $this->manufacturing_origin_country;
            }
        }

        $attributes = $this->resource->getAttributes();

        $delivery = [
            'available' => (bool) $this->delivery_available,
            'areas' => [],
            'all_governorates' => (bool) $this->delivery_available && $this->preparedAllGovernorates($attributes),
            'period' => null,
        ];

        if ($this->delivery_available) {
            // Public representation only ({id, name}); omitted when not loaded (as before).
            $delivery['areas'] = DeliveryAreaResource::collection($this->whenLoaded('deliveryAreas'));
            // Unspecified (NULL, 0..0 or a legacy incomplete / inverted range) => 0..0.
            $delivery['period'] = DeliveryPeriod::forResponse($this->delivery_from_days, $this->delivery_to_days);
        }

        $isAdmin = $request->routeIs('admin.*') || $request->is('api/v1/admin/*');

        // Collections prepared with the canonical Featured ordering carry `current_featured_sort`,
        // evaluated at the traversal reference time; serialize that same value. Otherwise
        // (single Show, etc.) evaluate the current state.
        $isCurrentlyFeatured = array_key_exists('current_featured_sort', $attributes)
            ? (bool) $attributes['current_featured_sort']
            : $this->featured_from !== null
                && $this->featured_from <= now()
                && $this->featured_until !== null
                && $this->featured_until >= now()
                && $this->featured_cancelled_at === null;

        $response = [
            'id' => $this->id,
            'name' => $this->name,
            // Admin: always present with the stored value (null, 0 or the price) so the dashboard
            // form can tell "not set" from 0. Public: omitted entirely while not announced (NULL / 0).
            'price' => $isAdmin
                ? ($this->price === null ? null : (float) $this->price)
                : $this->when(ProductPrice::isAnnounced($this->price), fn () => (float) $this->price),
            'description' => $this->description,
            'delivery' => $delivery,
            'specifications' => (object) $specifications,
            'is_new' => $this->is_new,
            'is_featured' => $isCurrentlyFeatured,
            'images' => $this->whenLoaded('images', function () {
                return $this->images->map(function ($image) {
                    return [
                        'id' => $image->id,
                        'url' => url('storage/'.$image->path),
                        'is_primary' => (bool) $image->is_primary,
                    ];
                });
            }),
            'mainImage' => $this->whenLoaded('mainImage', function () {
                return [
                    'id' => $this->mainImage->id,
                    'url' => url('storage/'.$this->mainImage->path),
                    'is_primary' => true,
                ];
            }),
            'galleryImages' => $this->whenLoaded('galleryImages', function () {
                return $this->galleryImages->map(function ($image) {
                    return [
                        'id' => $image->id,
                        'url' => url('storage/'.$image->path),
                        'is_primary' => false,
                    ];
                });
            }),
            'supplier' => new SupplierResource($this->whenLoaded('supplier')),
            'category' => new CategoryResource($this->whenLoaded('category')),
        ];

        if ($isAdmin) {
            $response['is_visible'] = (bool) $this->is_visible;
            $response['featured_from'] = $this->featured_from;
            $response['featured_until'] = $this->featured_until;
            $response['featured_cancelled_at'] = $this->featured_cancelled_at;
            $response['deleted_at'] = $this->deleted_at;
        }

        return $response;
    }

    /**
     * The flag must be prepared by the Product query/loading logic (withAllGovernoratesFlag,
     * applyIndexSort, loadResourceRelations); the Resource never queries. A missing flag is a
     * preparation bug: it fails loudly in local/testing and is reported elsewhere.
     *
     * @param  array<string, mixed>  $attributes
     */
    private function preparedAllGovernorates(array $attributes): bool
    {
        if (array_key_exists(Product::ALL_GOVERNORATES_ATTRIBUTE, $attributes)) {
            return (bool) $attributes[Product::ALL_GOVERNORATES_ATTRIBUTE];
        }

        $missing = new LogicException('ProductResource: delivery.all_governorates was not prepared for product '.$this->resource->getKey().'.');

        if (app()->environment(['local', 'testing'])) {
            throw $missing;
        }

        report($missing);

        return false;
    }
}
