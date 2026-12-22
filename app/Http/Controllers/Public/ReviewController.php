<?php

namespace App\Http\Controllers\Public;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Models\Review;
use App\Models\Service;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class ReviewController extends Controller
{
    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'type' => ['required', 'in:service,product'],
            'id' => ['required', 'integer'],
            'rating' => ['required', 'integer', 'min:1', 'max:5'],
            'title' => ['nullable', 'string', 'max:160'],
            'comment' => ['required', 'string', 'max:1000'],
        ]);

        $modelClass = $validated['type'] === 'service' ? Service::class : Product::class;
        $item = $modelClass::active()->findOrFail($validated['id']);

        $alreadyReviewed = Review::query()
            ->where('user_id', $request->user('web')->id)
            ->where('reviewable_type', $modelClass)
            ->where('reviewable_id', $item->id)
            ->exists();

        if ($alreadyReviewed) {
            return back()->with('error', 'You have already submitted a review for this item.');
        }

        Review::create([
            'user_id' => $request->user('web')->id,
            'reviewable_type' => $modelClass,
            'reviewable_id' => $item->id,
            'rating' => $validated['rating'],
            'title' => $validated['title'] ?? null,
            'comment' => $validated['comment'],
            'is_approved' => false,
            'status' => 'pending',
        ]);

        return back()->with('success', 'Thank you! Your review has been submitted and is awaiting admin approval.');
    }
}
