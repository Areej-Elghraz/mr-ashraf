<?php

namespace App\Http\Controllers\Public;

use App\Http\Controllers\Controller;
use App\Http\Requests\Notification\NotificationIndexRequest;
use App\Http\Requests\Notification\NotificationNewCountRequest;
use App\Http\Resources\NotificationResource;
use App\Models\PlatformNotification;
use App\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;
use Illuminate\Pagination\CursorPaginator;

class NotificationController extends Controller
{
    use ApiResponseTrait;

    public function index(NotificationIndexRequest $request): JsonResponse
    {
        // Read first: every publication numbered up to it is committed, so the page and
        // meta.latest_id describe one consistent state.
        $latestId = PlatformNotification::latestPublishedSeq();

        $query = PlatformNotification::query()
            ->publiclyVisible()
            ->where('platform_notifications.published_seq', '<=', $latestId);
        $totalCount = (clone $query)->count();

        $notifications = $query->withSubjectImage()->applyIndexSort()->paginateOrLimit($request);

        $meta = ['total_count' => $totalCount];

        // The first page tells the app which marker to store as its next after_id.
        if (! $notifications instanceof CursorPaginator || $notifications->onFirstPage()) {
            $meta['latest_id'] = $latestId;
        }

        $data = $this->formatCollectionResponse(NotificationResource::collection($notifications), $meta);

        return $this->successResponse($data, 'تم جلب الإشعارات بنجاح.');
    }

    public function newCount(NotificationNewCountRequest $request): JsonResponse
    {
        return $this->successResponse(
            PlatformNotification::newCountSince($request->afterId()),
            'تم جلب عدد الإشعارات الجديدة بنجاح.'
        );
    }
}
