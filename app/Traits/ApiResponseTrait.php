<?php

namespace App\Traits;

use Illuminate\Http\JsonResponse;

trait ApiResponseTrait
{
    /**
     * Safely format a resource collection ensuring 'data' envelope exists,
     * even for unpaginated collections, and merge extra meta.
     */
    protected function formatCollectionResponse($resourceCollection, array $extraMeta = []): array
    {
        $data = $resourceCollection->response()->getData(true);
        if (! isset($data['data'])) {
            $data = ['data' => $resourceCollection->resolve()];
        }
        $data['meta'] = array_merge($data['meta'] ?? [], $extraMeta);

        return $data;
    }

    /**
     * Return a success JSON response.
     */
    protected function successResponse(mixed $data = [], string $message = 'تم تنفيذ العملية بنجاح.', int $code = 200): JsonResponse
    {
        // Handle pagination responses where data has meta/links
        // If data is an array containing 'data' and 'meta', we can merge it so meta is at root
        if (is_array($data) && array_key_exists('data', $data)) {
            $response = [
                'success' => true,
                'message' => $message,
                'data' => $data['data'],
            ];

            $meta = $data['meta'] ?? [];
            if (is_array($response['data'])) {
                $meta['count'] = count($response['data']);
            }
            $response['meta'] = $meta;

            if (isset($data['links'])) {
                $response['links'] = $data['links'];
            }

            return response()->json($response, $code);
        }

        // Standard empty object fallback
        if (is_array($data) && empty($data)) {
            $data = new \stdClass;
        }

        // If it's a simple flat array of items (like a collection without pagination), inject meta count
        if (is_array($data) && array_is_list($data) && ! empty($data)) {
            return response()->json([
                'success' => true,
                'message' => $message,
                'data' => $data,
                'meta' => [
                    'count' => count($data),
                ],
            ], $code);
        }

        return response()->json([
            'success' => true,
            'message' => $message,
            'data' => $data,
        ], $code);
    }

    /**
     * Return an error JSON response.
     */
    protected function errorResponse(string $message = 'البيانات المدخلة غير صحيحة.', mixed $errors = null, int $code = 400): JsonResponse
    {
        return response()->json([
            'success' => false,
            'message' => $message,
            'errors' => $errors,
        ], $code);
    }
}
