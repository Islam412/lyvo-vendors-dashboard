<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Controller;
use App\Http\Requests\collections\createRequest;
use App\Http\Requests\collections\editRequest;
use App\Models\Category;
use App\Models\Collection;
use App\Services\ActivityLogsService;
use Illuminate\Support\Facades\DB;

class CollectionController extends Controller
{
    protected $ActivityLogsService;

    public function __construct(ActivityLogsService $ActivityLogsService)
    {
        $this->ActivityLogsService = $ActivityLogsService;

        $this->middleware('permissionMiddleware:read-collections')->only('index');
        $this->middleware('permissionMiddleware:create-collections')->only(['create', 'store', 'importView']);
        $this->middleware('permissionMiddleware:update-collections')->only(['edit', 'update']);
        $this->middleware('permissionMiddleware:delete-collections')->only('destroy');
    }

    public function index()
    {
        $collections = Collection::with(['parentCollection.category'])
            ->withCount('products')
            ->orderBy('id')
            ->get();

        return view('Dashboard.collections.index')->with([
            'collections' => $collections,
        ]);
    }

    public function create()
    {
        return view('Dashboard.collections.create')->with([
            'categories' => $this->parentCategories(),
        ]);
    }

    public function importView()
    {
        return view('Dashboard.taxonomy.import')->with([
            'title'       => trans('admin.Import Collections'),
            'heading'     => trans('admin.Import Collections'),
            'fileLabel'   => trans('admin.Collections file (collection.xlsx)'),
            'notes'       => trans('admin.Taxonomy import collections notes'),
            'importUrl'   => route('dashboard.sync.collections.import'),
            'indexUrl'    => route('dashboard.collections.index'),
            'indexLabel'  => trans('admin.Collections'),
            'buttonLabel' => trans('admin.Import Collections'),
        ]);
    }

    public function store(createRequest $request)
    {
        try {
            DB::beginTransaction();

            $collection = Collection::create($request->only('parent_collection_id', 'en', 'ar', 'status'));

            DB::commit();

            $this->log($collection->id, 'create');

            return redirect(route('dashboard.collections.index'))->with('success', trans('admin.success'));
        } catch (\Exception $ex) {
            DB::rollBack();

            return redirect(route('dashboard.collections.index'))->with('error', trans('admin.Failed'));
        }
    }

    public function edit($id)
    {
        $data = Collection::findOrFail($id);

        return view('Dashboard.collections.edit')->with([
            'data'       => $data,
            'categories' => $this->parentCategories(),
        ]);
    }

    public function update(editRequest $request, $id)
    {
        try {
            DB::beginTransaction();

            $collection = Collection::findOrFail($id);
            $collection->update($request->only('parent_collection_id', 'en', 'ar', 'status'));

            DB::commit();

            $this->log($collection->id, 'update');

            return redirect(route('dashboard.collections.index'))->with('success', trans('admin.success'));
        } catch (\Exception $ex) {
            DB::rollBack();

            return redirect(route('dashboard.collections.index'))->with('error', trans('admin.Failed'));
        }
    }

    public function destroy($id)
    {
        $collection = Collection::findOrFail($id);
        $collection->delete();

        $this->log($id, 'delete');

        return redirect(route('dashboard.collections.index'))->with('success', trans('admin.success'));
    }

    /**
     * Categories grouped with their parent collections for the collection parent select.
     */
    private function parentCategories()
    {
        return Category::with(['parentCollections' => function ($query) {
            $query->orderBy('id');
        }])
            ->orderBy('id')
            ->get()
            ->filter(function ($category) {
                return $category->parentCollections->isNotEmpty();
            })
            ->values();
    }

    private function log($id, $description)
    {
        $this->ActivityLogsService->insert([
            'subject_id'   => $id,
            'subject_type' => 'App\Models\Collection',
            'description'  => $description,
            'causer_id'    => auth('user')->user()->id,
            'causer_type'  => 'App\Models\User',
            'properties'   => null,
        ]);
    }
}
