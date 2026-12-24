<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AiKnowledgeEntry;
use App\Services\Admin\ActivityLogService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

class KnowledgeBaseController extends Controller
{
    public function __construct(private readonly ActivityLogService $activityLog)
    {
    }

    public function index(Request $request): View
    {
        $query = AiKnowledgeEntry::query()->orderBy('category')->orderBy('sort_order')->orderBy('title');

        if ($category = $request->input('category')) {
            $query->where('category', $category);
        }
        if ($search = trim((string) $request->input('q', ''))) {
            $like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $search) . '%';
            $query->where(fn ($q) => $q->where('title', 'like', $like)->orWhere('content', 'like', $like));
        }

        $entries = $query->paginate(20)->withQueryString();
        $categories = AiKnowledgeEntry::CATEGORIES;

        return view('admin.knowledge-base.index', compact('entries', 'categories'));
    }

    public function create(): View
    {
        $entry = new AiKnowledgeEntry(['language' => 'en-IN', 'is_active' => true, 'sort_order' => 0]);
        $categories = AiKnowledgeEntry::CATEGORIES;

        return view('admin.knowledge-base.form', compact('entry', 'categories'));
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $this->validateEntry($request);
        $validated['slug'] = $this->uniqueSlug(($validated['slug'] ?? '') ?: $validated['title']);
        $validated['sort_order'] = (int) ($validated['sort_order'] ?? 0);
        $validated['keywords'] = $this->parseKeywords($request->input('keywords_text', ''));
        $validated['is_active'] = $request->boolean('is_active');
        $validated['updated_by_admin_id'] = auth('admin')->id();

        $entry = AiKnowledgeEntry::create($validated);
        $this->activityLog->log('knowledge_base', "Created AI knowledge entry '{$entry->title}'", $entry, [], null, 'created');

        return redirect()->route('admin.knowledge-base.index')->with('success', "Knowledge entry '{$entry->title}' created.");
    }

    public function edit(AiKnowledgeEntry $knowledgeBase): View
    {
        $entry = $knowledgeBase;
        $categories = AiKnowledgeEntry::CATEGORIES;

        return view('admin.knowledge-base.form', compact('entry', 'categories'));
    }

    public function update(Request $request, AiKnowledgeEntry $knowledgeBase): RedirectResponse
    {
        $validated = $this->validateEntry($request, $knowledgeBase->id);
        $validated['slug'] = $this->uniqueSlug(($validated['slug'] ?? '') ?: $validated['title'], $knowledgeBase->id);
        $validated['sort_order'] = (int) ($validated['sort_order'] ?? 0);
        $validated['keywords'] = $this->parseKeywords($request->input('keywords_text', ''));
        $validated['is_active'] = $request->boolean('is_active');
        $validated['updated_by_admin_id'] = auth('admin')->id();

        $knowledgeBase->update($validated);
        $this->activityLog->log('knowledge_base', "Updated AI knowledge entry '{$knowledgeBase->title}'", $knowledgeBase, [], null, 'updated');

        return redirect()->route('admin.knowledge-base.index')->with('success', "Knowledge entry '{$knowledgeBase->title}' updated.");
    }

    public function destroy(AiKnowledgeEntry $knowledgeBase): RedirectResponse
    {
        $title = $knowledgeBase->title;
        $knowledgeBase->delete();
        $this->activityLog->log('knowledge_base', "Deleted AI knowledge entry '{$title}'", null, [], null, 'deleted');

        return redirect()->route('admin.knowledge-base.index')->with('success', "Knowledge entry '{$title}' deleted.");
    }

    private function validateEntry(Request $request, ?int $ignoreId = null): array
    {
        $allowedCategories = implode(',', array_keys(AiKnowledgeEntry::CATEGORIES));

        return $request->validate([
            'category' => ['required', "in:{$allowedCategories}"],
            'title' => ['required', 'string', 'max:180'],
            'slug' => ['nullable', 'string', 'max:180'],
            'language' => ['required', 'in:en-IN,hi-IN,te-IN'],
            'content' => ['required', 'string', 'max:4000'],
            'source_url' => ['nullable', 'string', 'max:255'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:9999'],
        ]);
    }

    private function uniqueSlug(string $input, ?int $ignoreId = null): string
    {
        $base = Str::slug($input) ?: 'entry';
        $slug = $base;
        $i = 1;

        while (AiKnowledgeEntry::query()
            ->where('slug', $slug)
            ->when($ignoreId, fn ($q) => $q->where('id', '!=', $ignoreId))
            ->exists()) {
            $slug = $base . '-' . (++$i);
        }

        return $slug;
    }

    /**
     * @return array<int, string>
     */
    private function parseKeywords(?string $text): array
    {
        return collect(explode(',', (string) $text))
            ->map(fn ($k) => trim($k))
            ->filter()
            ->unique()
            ->values()
            ->all();
    }
}
