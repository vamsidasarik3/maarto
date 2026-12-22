<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Review;
use App\Services\Admin\ActivityLogService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ReviewController extends Controller
{
    public function __construct(private readonly ActivityLogService $activityLog)
    {
    }

    public function index(Request $request): View
    {
        $query = Review::query()->with(['user', 'reviewable'])->latest();

        if ($request->filled('approved')) {
            $query->where('is_approved', $request->boolean('approved'));
        }

        if ($status = $request->input('status')) {
            $query->where('status', $status);
        }

        $reviews = $query->paginate(20)->withQueryString();

        return view('admin.reviews.index', compact('reviews'));
    }

    public function toggleApproval(Review $review): RedirectResponse
    {
        $newApproved = ! $review->is_approved;
        $review->update([
            'is_approved' => $newApproved,
            'status' => $newApproved ? 'approved' : 'hidden',
        ]);

        if ($review->reviewable && method_exists($review->reviewable, 'recalculateRating')) {
            $review->reviewable->recalculateRating();
        }

        $state = $newApproved ? 'approved' : 'hidden';
        $this->activityLog->log('reviews', "Marked review #{$review->id} as {$state}", $review, [], null, $state);

        return back()->with('success', "Review #{$review->id} marked as {$state}.");
    }

    public function moderate(Request $request, Review $review): RedirectResponse
    {
        $validated = $request->validate([
            'status' => ['required', 'in:approved,rejected,hidden'],
        ]);

        $status = $validated['status'];
        $review->update([
            'status' => $status,
            'is_approved' => $status === 'approved',
        ]);

        if ($review->reviewable && method_exists($review->reviewable, 'recalculateRating')) {
            $review->reviewable->recalculateRating();
        }

        $this->activityLog->log('reviews', "Moderated review #{$review->id} -> {$status}", $review, [], null, $status);

        return back()->with('success', "Review #{$review->id} marked as {$status}.");
    }

    public function destroy(Review $review): RedirectResponse
    {
        $reviewable = $review->reviewable;
        $id = $review->id;
        $review->delete();

        if ($reviewable && method_exists($reviewable, 'recalculateRating')) {
            $reviewable->recalculateRating();
        }

        $this->activityLog->log('reviews', "Deleted review #{$id}", null, [], null, 'deleted');

        return back()->with('success', "Review #{$id} deleted.");
    }
}
