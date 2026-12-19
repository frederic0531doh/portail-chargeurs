<?php

namespace App\Http\Controllers\Portail\App;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Portail\Support\DemoData;
use Illuminate\Contracts\View\View;

/** Écrans provisoires du DUT. Le BSC a les siens : BscController. */
abstract class DocumentController extends Controller
{
    abstract protected function code(): string;

    public function index(): View
    {
        return view('portail.app.documents.index', [
            'doc' => $this->key(),
            'documents' => collect(DemoData::documents())->where('code', $this->code())->values(),
        ]);
    }

    public function create(): View
    {
        return view('portail.app.documents.create', ['doc' => $this->key()]);
    }

    protected function showDocument(string $uuid): View
    {
        return view('portail.app.documents.show', [
            'doc' => $this->key(),
            'document' => $this->findOrFail($uuid),
        ]);
    }

    /** @return array<string, string> */
    protected function findOrFail(string $uuid): array
    {
        // TODO portail-api : liaison {dut:uuid} et $this->authorize('view', …)
        return DemoData::document($this->code(), $uuid) ?? abort(404);
    }

    protected function key(): string
    {
        return strtolower($this->code());
    }
}
