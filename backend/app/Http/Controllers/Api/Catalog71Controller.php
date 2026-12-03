<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\Catalog71\Catalog71Directories;
use App\Services\Catalog71\Catalog71Products;
use DomainException;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use RuntimeException;

final class Catalog71Controller extends Controller
{
    private const SLUG = 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/D';

    public function index(
        Request $request,
        Catalog71Products $products
    ): JsonResponse {
        $products->actor();

        $data = $request->validate([
            'q' => [
                'sometimes',
                'string',
                'max:64',
            ],

            'status' => [
                'sometimes',
                'in:all,draft,active,archived',
            ],

            'limit' => [
                'sometimes',
                'integer',
                'min:1',
                'max:50',
            ],

            'before_id' => [
                'sometimes',
                'integer',
                'min:1',
            ],

            'view' => [
                'sometimes',
                'in:management',
            ],

            'page' => [
                'sometimes',
                'integer',
                'min:1',
                'max:100000',
            ],

            'brand_id' => [
                'sometimes',
                'integer',
                'min:1',
            ],

            'category_id' => [
                'sometimes',
                'integer',
                'min:1',
            ],

            'audience_id' => [
                'sometimes',
                'integer',
                'min:1',
            ],

            'stock_status' => [
                'sometimes',
                'in:all,in_stock,out_of_stock',
            ],

            'sort' => [
                'sometimes',
                'in:newest,updated,name_asc,name_desc,price_asc,price_desc,stock_asc,stock_desc',
            ],
        ]);

        if (($data['view'] ?? null) === 'management') {
            return $this->run(
                fn () => app(
                    \App\Services\Catalog75\Catalog754ProductList::class
                )->page($data)
            );
        }

        return $this->run(
            fn () => $products->page($data)
        );
    }

    public function show(
        int $productId,
        Catalog71Products $products
    ): JsonResponse {
        return $this->run(fn () => $products->show($productId));
    }

    public function create(
        Request $request,
        Catalog71Products $products
    ): JsonResponse {
        $products->actor();

        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'slug' => ['nullable', 'string', 'max:255', self::SLUG],
        ]);

        return $this->run(fn () => $products->create($data), 201);
    }


    public function editorContext(
        ?int $productId = null
    ): JsonResponse {
        return $this->run(
            fn () => app(
                \App\Services\Catalog75\Catalog7543Editor::class
            )->read($productId)
        );
    }

    public function editorSave(
        Request $request,
        Catalog71Products $products
    ): JsonResponse {
        $products->actor();

        $actions = 'details,translation,status,attribute,'
            . 'attribute_remove,variant_create,variant_update,'
            . 'image_upload,image_update,image_remove';

        $maxAmount = (int) config(
            'pricing73.max_amount_minor',
            100000000000
        );

        $input = $request->validate([
            'operation_key' => ['required', 'uuid'],

            'product_id' => [
                'present', 'nullable', 'integer', 'min:1',
            ],

            'expected_revision' => [
                'required', 'integer', 'min:0', 'max:2147483646',
            ],

            'warehouse_id' => [
                'nullable', 'integer', 'min:1',
            ],

            'changes' => ['present', 'array', 'max:500'],

            'changes.*' => [
                'required', 'array:action,data',
            ],

            'changes.*.action' => [
                'required', 'in:' . $actions,
            ],

            'changes.*.data' => ['required', 'array'],

            'commerce' => ['present', 'array', 'max:200'],

            'commerce.*' => [
                'required',
                'array:variant_id,new_index,price,supplier,quantity',
            ],

            'commerce.*.variant_id' => [
                'nullable', 'integer', 'min:1',
            ],

            'commerce.*.new_index' => [
                'nullable', 'integer', 'min:0', 'max:49',
            ],

            'commerce.*.price' => [
                'sometimes', 'array:price_minor,compare_at_minor,expected_revision',
            ],

            'commerce.*.price.price_minor' => [
                'required_with:commerce.*.price',
                'integer', 'min:0', 'max:' . $maxAmount,
            ],

            'commerce.*.price.compare_at_minor' => [
                'nullable', 'integer', 'min:1', 'max:' . $maxAmount,
            ],

            'commerce.*.price.expected_revision' => [
                'required_with:commerce.*.price',
                'integer', 'min:0', 'max:2147483646',
            ],

            'commerce.*.supplier' => [
                'sometimes',
                'array:supplier_id,cost_minor,tax_mode,min_order_quantity,expected_revision',
            ],

            'commerce.*.supplier.supplier_id' => [
                'required_with:commerce.*.supplier',
                'integer', 'min:1',
            ],

            'commerce.*.supplier.cost_minor' => [
                'required_with:commerce.*.supplier',
                'integer', 'min:1', 'max:' . $maxAmount,
            ],

            'commerce.*.supplier.tax_mode' => [
                'required_with:commerce.*.supplier',
                'in:net,gross',
            ],

            'commerce.*.supplier.min_order_quantity' => [
                'required_with:commerce.*.supplier',
                'integer', 'min:1', 'max:1000000',
            ],

            'commerce.*.supplier.expected_revision' => [
                'required_with:commerce.*.supplier',
                'integer', 'min:0', 'max:2147483646',
            ],

            'commerce.*.quantity' => [
                'sometimes',
                'integer',
                'min:0',
                'max:' . (int) config(
                    'warehouse72.max_line_quantity',
                    1000000
                ),
            ],
        ]);

        if (
            !array_is_list($input['changes'])
            || !array_is_list($input['commerce'])
        ) {
            abort(422, 'Invalid editor lists');
        }

        $changes = [];

        $newVariantCount = 0;
        $imageBytes = 0;
        $statusCount = 0;

        foreach ($input['changes'] as $change) {
            $action = $change['action'];

            $values = \Illuminate\Support\Facades\Validator::make(
                $change['data'],
                $this->actionRules($action)
            )->validate();

            if ($action === 'variant_create') {
                $newVariantCount++;

                $values['is_active'] =
                    (bool) ($values['is_active'] ?? true);
            }

            if ($action === 'status') {
                $statusCount++;
            }

            if ($action === 'image_upload') {
                $imageBytes += strlen($values['base64']);
            }

            $changes[] = [
                'action' => $action,
                'data' => $values,
            ];
        }

        if (
            $newVariantCount > 50
            || $statusCount > 1
            || $imageBytes > 5592408
        ) {
            abort(422, 'Editor limits exceeded');
        }

        /*
         * Дополнительная проверка вложенных структур.
         */

        foreach ($input['commerce'] as $line) {
            if (isset($line['price'])) {
                \Illuminate\Support\Facades\Validator::make(
                    $line['price'],
                    [
                        'price_minor' => [
                            'required', 'integer',
                            'min:0', 'max:' . $maxAmount,
                        ],
                        'expected_revision' => [
                            'required', 'integer',
                            'min:0', 'max:2147483646',
                        ],
                    ]
                )->validate();
            }

            if (isset($line['supplier'])) {
                \Illuminate\Support\Facades\Validator::make(
                    $line['supplier'],
                    [
                        'supplier_id' => [
                            'required', 'integer', 'min:1',
                        ],
                        'cost_minor' => [
                            'required', 'integer',
                            'min:1', 'max:' . $maxAmount,
                        ],
                        'tax_mode' => [
                            'required', 'in:net,gross',
                        ],
                        'min_order_quantity' => [
                            'required', 'integer',
                            'min:1', 'max:1000000',
                        ],
                        'expected_revision' => [
                            'required', 'integer',
                            'min:0', 'max:2147483646',
                        ],
                    ]
                )->validate();
            }
        }

        $input['changes'] = $changes;

        return $this->run(
            fn () => app(
                \App\Services\Catalog75\Catalog7543Editor::class
            )->save($input)
        );
    }


    public function createComplete(
        Request $request,
        Catalog71Products $products
    ): JsonResponse {
        $products->actor();

        $rules = [
            'operation_key' => [
                'required',
                'uuid',
            ],

            'status' => [
                'required',
                'in:draft,active',
            ],

            'translation' => [
                'required',
                'array:name,slug,short_description,description,seo_title,seo_description',
            ],

            'details' => [
                'required',
                'array:brand_id,category_ids,primary_category_id,audience_ids',
            ],

            'attributes' => [
                'sometimes',
                'array',
                'max:100',
            ],

            'attributes.*' => [
                'required',
                'array:attribute_id,value',
            ],

            'attributes.*.attribute_id' => [
                'required',
                'integer',
                'min:1',
                'distinct',
            ],

            'attributes.*.value' => [
                'present',
            ],

            'warehouse_id' => [
                'nullable',
                'integer',
                'min:1',
            ],

            'variants' => [
                'present',
                'array',
                'max:50',
            ],

            'variants.*' => [
                'required',
                'array:sku,barcode,weight_grams,option_ids,is_active,price_minor,compare_at_minor,quantity',
            ],

            'variants.*.price_minor' => [
                'nullable',
                'integer',
                'min:0',
                'max:100000000000',
            ],

            'variants.*.compare_at_minor' => [
                'nullable',
                'integer',
                'min:1',
                'max:100000000000',
            ],

            'variants.*.quantity' => [
                'sometimes',
                'integer',
                'min:0',
                'max:1000000',
            ],
        ];

        /*
         * Повторно используем проверенные правила
         * обычного редактора каталога.
         */

        foreach ($this->actionRules('translation') as $field => $rule) {
            if ($field !== 'locale') {
                $rules['translation.' . $field] = $rule;
            }
        }

        foreach ($this->actionRules('details') as $field => $rule) {
            $rules['details.' . $field] = $rule;
        }

        foreach ($this->actionRules('variant_create') as $field => $rule) {
            if ($field !== 'sort_order') {
                $rules['variants.*.' . $field] = $rule;
            }
        }

        $data = $request->validate($rules);

        if (!array_is_list($data['variants'])) {
            abort(422, 'Variants must be a list');
        }

        return $this->run(
            fn () => app(
                \App\Services\Catalog75\Catalog7543Creation::class
            )->create($data),
            201
        );
    }

    public function change(
        Request $request,
        int $productId,
        Catalog71Products $products
    ): JsonResponse {
        $products->actor();

        $actions = 'details,translation,status,attribute,attribute_remove,'
            . 'variant_create,variant_update,image_upload,image_update,image_remove';

        $base = $request->validate([
            'action' => ['required', 'in:batch,' . $actions],
            'expected_revision' => [
                'required', 'integer', 'min:0', 'max:2147483646',
            ],
        ]);

        if ($base['action'] === 'batch') {
            $input = $request->validate([
                'changes' => ['required', 'array', 'min:1', 'max:500'],
                'changes.*.action' => ['required', 'in:' . $actions],
                'changes.*.data' => ['required', 'array'],
            ]);

            $changes = [];
            $imageBytes = 0;

            foreach ($input['changes'] as $change) {
                $data = \Illuminate\Support\Facades\Validator::make(
                    $change['data'],
                    $this->actionRules($change['action'])
                )->validate();

                if ($change['action'] === 'image_upload') {
                    $imageBytes += strlen($data['base64']);

                    if ($imageBytes > 5592408) {
                        abort(422, 'Combined image size limit exceeded');
                    }
                }

                $changes[] = [
                    'action' => $change['action'],
                    'data' => $data,
                ];
            }

            return $this->run(fn () => $products->changeBatch(
                $productId,
                (int) $base['expected_revision'],
                $changes
            ));
        }

        $data = $request->validate(
            $this->actionRules($base['action'])
        );

        return $this->run(fn () => $products->change(
            $productId,
            $base['action'],
            (int) $base['expected_revision'],
            $data
        ));
    }

    private function actionRules(string $action): array
    {
        return match ($action) {
            'details' => [
                'audience_ids' => [
                    'sometimes',
                    'array',
                    'max:100',
                ],

                'audience_ids.*' => [
                    'integer',
                    'min:1',
                    'distinct',
                ],

                'brand_id' => ['present', 'nullable', 'integer', 'min:1'],
                'category_ids' => ['present', 'array', 'max:30'],
                'category_ids.*' => ['integer', 'min:1', 'distinct'],
                'primary_category_id' => [
                    'present', 'nullable', 'integer', 'min:1',
                ],
            ],

            'translation' => [
                'locale' => ['required', 'in:uk,ru,en'],
                'name' => ['required', 'string', 'max:255'],
                'slug' => ['nullable', 'string', 'max:255', self::SLUG],
                'short_description' => ['nullable', 'string', 'max:2000'],
                'description' => ['nullable', 'string', 'max:30000'],
                'seo_title' => ['nullable', 'string', 'max:255'],
                'seo_description' => ['nullable', 'string', 'max:320'],
            ],

            'status' => [
                'status' => ['required', 'in:draft,active,archived'],
            ],

            'attribute' => [
                'attribute_id' => ['required', 'integer', 'min:1'],
                'value' => ['present'],
            ],

            'attribute_remove' => [
                'attribute_id' => ['required', 'integer', 'min:1'],
            ],

            'variant_create' => [
                'is_active' => [
                    'sometimes',
                    'boolean',
                ],
                'sku' => [
                    'nullable', 'string', 'max:100',
                    'regex:/^[A-Za-z0-9][A-Za-z0-9._-]*$/D',
                ],
                'barcode' => ['nullable', 'string', 'max:100'],
                'weight_grams' => [
                    'nullable', 'integer', 'min:1', 'max:1000000',
                ],
                'sort_order' => [
                    'sometimes', 'integer', 'min:0', 'max:1000000',
                ],
                'option_ids' => ['present', 'array', 'max:20'],
                'option_ids.*' => ['integer', 'min:1', 'distinct'],
            ],

            'variant_update' => [
                'variant_id' => ['required', 'integer', 'min:1'],
                'barcode' => ['nullable', 'string', 'max:100'],
                'is_active' => ['required', 'boolean'],
                'sort_order' => [
                    'required', 'integer', 'min:0', 'max:1000000',
                ],
                'weight_grams' => [
                    'nullable', 'integer', 'min:1', 'max:1000000',
                ],
            ],

            'image_upload' => [
                'base64' => ['required', 'string', 'max:2796204'],
                'alt_uk' => ['nullable', 'string', 'max:255'],
                'alt_ru' => ['nullable', 'string', 'max:255'],
            ],

            'image_update' => [
                'image_id' => ['required', 'integer', 'min:1'],
                'is_primary' => ['required', 'boolean'],
                'sort_order' => [
                    'required', 'integer', 'min:0', 'max:1000000',
                ],
                'alt_uk' => ['nullable', 'string', 'max:255'],
                'alt_ru' => ['nullable', 'string', 'max:255'],
            ],

            'image_remove' => [
                'image_id' => ['required', 'integer', 'min:1'],
            ],
        };
    }

    public function history(
        int $productId,
        Catalog71Products $products
    ): JsonResponse {
        return $this->run(fn () => $products->history($productId));
    }

    public function lookups(
        Catalog71Directories $directories
    ): JsonResponse {
        return $this->run(fn () => $directories->lookups());
    }

    public function directory(
        Request $request,
        string $kind,
        Catalog71Products $products,
        Catalog71Directories $directories
    ): JsonResponse {
        $products->actor();

        if ($kind === 'audience') {
            $data = $request->validate([
                'id' => [
                    'nullable',
                    'integer',
                    'min:1',
                ],

                'expected_revision' => [
                    'required',
                    'integer',
                    'min:0',
                    'max:2147483646',
                ],

                'name' => [
                    'required',
                    'string',
                    'max:120',
                ],

                'name_ru' => [
                    'required',
                    'string',
                    'max:120',
                ],

                'slug' => [
                    'required',
                    'string',
                    'max:64',
                    self::SLUG,
                ],

                'is_active' => [
                    'required',
                    'boolean',
                ],

                'sort_order' => [
                    'required',
                    'integer',
                    'min:0',
                    'max:1000000',
                ],
            ]);

            return $this->run(
                fn () => $directories->save(
                    $kind,
                    $data
                )
            );
        }

        $data = $request->validate([
            'id' => ['nullable', 'integer', 'min:1'],
            'expected_revision' => [
                'required', 'integer', 'min:0', 'max:2147483646',
            ],
            'name' => ['required', 'string', 'max:200'],
            'slug' => ['required', 'string', 'max:200', self::SLUG],
            'is_active' => ['required', 'boolean'],
            'parent_id' => ['nullable', 'integer', 'min:1'],
            'sort_order' => [
                'sometimes', 'integer', 'min:0', 'max:1000000',
            ],
            'description' => ['nullable', 'string', 'max:10000'],
            'seo_title' => ['nullable', 'string', 'max:255'],
            'seo_description' => ['nullable', 'string', 'max:320'],
        ]);

        return $this->run(fn () => $directories->save($kind, $data));
    }

    public function directoryHistory(
        string $kind,
        int $entityId,
        Catalog71Directories $directories
    ): JsonResponse {
        return $this->run(
            fn () => $directories->history($kind, $entityId)
        );
    }

    private function run(
        callable $callback,
        int $status = 200
    ): JsonResponse {
        try {
            return response()->json($callback(), $status)
                ->header('Cache-Control', 'no-store');

        } catch (DomainException $exception) {
            return response()->json([
                'message' => $exception->getMessage(),
            ], 409)->header('Cache-Control', 'no-store');

        } catch (QueryException $exception) {
            if ((string) $exception->getCode() === '23505') {
                return response()->json([
                    'message' => 'Duplicate SKU, barcode or slug',
                ], 409)->header('Cache-Control', 'no-store');
            }

            report($exception);

            return response()->json([
                'message' => 'Catalog database operation failed',
            ], 503)->header('Cache-Control', 'no-store');

        } catch (RuntimeException $exception) {
            // Authorization and HTTP exceptions must retain
            // their original status codes.
            if ($exception instanceof
                \Symfony\Component\HttpKernel\Exception\HttpExceptionInterface
                || $exception instanceof
                \Illuminate\Auth\Access\AuthorizationException) {
                throw $exception;
            }

            report($exception);

            return response()->json([
                'message' => 'Catalog integrity or storage check failed',
            ], 503)->header('Cache-Control', 'no-store');
        }
    }
}
