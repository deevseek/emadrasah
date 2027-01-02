<?php

namespace App\Http\Controllers\Website;

use App\Http\Controllers\Controller;
use App\Http\Requests\Website\SaveContentRequest;
use App\Services\Website\WebsiteContentService;

class WebsiteContentController extends Controller
{
    private const TYPES = WebsiteContentService::TYPES;

    private function meta(string $type): array
    {
        return self::TYPES[$type] ?? abort(404);
    }

    public function index(string $type)
    {
        $meta = $this->meta($type);

        return view('website.admin.content-index', [
            'type' => $type,
            'meta' => $meta,
            'items' => $meta['model']::latest()->paginate(15),
        ]);
    }

    public function create(string $type)
    {
        return view('website.admin.content-form', ['type' => $type, 'meta' => $this->meta($type), 'item' => null]);
    }

    public function store(SaveContentRequest $request, string $type, WebsiteContentService $service)
    {
        $meta = $this->meta($type);
        $service->save($request, $type);

        return redirect()->route('website.content.index', $type)->with('status', ucfirst($meta['singular']).' berhasil ditambahkan.');
    }

    public function edit(string $type, int $id)
    {
        $meta = $this->meta($type);

        return view('website.admin.content-form', ['type' => $type, 'meta' => $meta, 'item' => $meta['model']::findOrFail($id)]);
    }

    public function update(SaveContentRequest $request, string $type, int $id, WebsiteContentService $service)
    {
        $meta = $this->meta($type);
        $item = $meta['model']::findOrFail($id);
        $service->save($request, $type, $item);

        return back()->with('status', ucfirst($meta['singular']).' berhasil diperbarui.');
    }

    public function destroy(string $type, int $id, WebsiteContentService $service)
    {
        $meta = $this->meta($type);
        $item = $meta['model']::findOrFail($id);
        $service->delete($item, $type);

        return back()->with('status', ucfirst($meta['singular']).' berhasil dihapus.');
    }
}