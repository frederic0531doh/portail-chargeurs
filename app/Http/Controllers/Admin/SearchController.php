<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Support\Admin\ReferenceSearch;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

class SearchController extends Controller
{
    public function __invoke(Request $request, ReferenceSearch $search): View
    {
        $query = $request->query('q');
        $term = is_string($query) ? mb_substr(trim($query), 0, 40) : '';

        return view('admin.search', [
            'term' => $term,
            'results' => $search->find($request->user(), $term),
        ]);
    }
}
