<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Controller;
use App\Http\Requests\categories\createRequest;
use App\Http\Requests\categories\editRequest;
use App\Models\Category;
use App\Services\ActivityLogsService;
use Illuminate\Support\Facades\DB;

class CategoryController extends Controller
{
    protected $ActivityLogsService;

    public function __construct(ActivityLogsService $ActivityLogsService)
    {
        $this->ActivityLogsService = $ActivityLogsService;

        $this->middleware('permissionMiddleware:read-categories')->only('index');
        $this->middleware('permissionMiddleware:create-categories')->only(['create', 'store', 'importView']);
        $this->middleware('permissionMiddleware:update-categories')->only(['edit', 'update']);
        $this->middleware('permissionMiddleware:delete-categories')->only('destroy');
    }

    public function index()
    {
        $categories = Category::withCount('parentCollections')->orderBy('id')->get();

        return view('Dashboard.categories.index')->with([
            'categories' => $categories,
        ]);
    }

    public function create()
    {
        return view('Dashboard.categories.create');
    }

    public function importView()
    {
        return view('Dashboard.taxonomy.import')->with([
            'title'       => trans('admin.Import Categories'),
            'heading'     => trans('admin.Import Categories'),
            'fileLabel'   => trans('admin.Categories file (category.xlsx)'),
            'notes'       => trans('admin.Taxonomy import categories notes'),
            'importUrl'   => route('dashboard.sync.categories.import'),
            'indexUrl'    => route('dashboard.categories.index'),
            'indexLabel'  => trans('admin.Categories'),
            'buttonLabel' => trans('admin.Import Categories'),
        ]);
    }

    public function store(createRequest $request)
    {
        try {
            DB::beginTransaction();

            $category = Category::create($request->only('en', 'ar', 'status'));

            DB::commit();

            $this->log($category->id, 'create');

            return redirect(route('dashboard.categories.index'))->with('success', trans('admin.success'));
        } catch (\Exception $ex) {
            DB::rollBack();

            return redirect(route('dashboard.categories.index'))->with('error', trans('admin.Failed'));
        }
    }

    public function edit($id)
    {
        $data = Category::findOrFail($id);

        return view('Dashboard.categories.edit')->with([
            'data' => $data,
        ]);
    }

    public function update(editRequest $request, $id)
    {
        try {
            DB::beginTransaction();

            $category = Category::findOrFail($id);
            $category->update($request->only('en', 'ar', 'status'));

            DB::commit();

            $this->log($category->id, 'update');

            return redirect(route('dashboard.categories.index'))->with('success', trans('admin.success'));
        } catch (\Exception $ex) {
            DB::rollBack();

            return redirect(route('dashboard.categories.index'))->with('error', trans('admin.Failed'));
        }
    }

    public function destroy($id)
    {
        $category = Category::findOrFail($id);
        $category->delete();

        $this->log($id, 'delete');

        return redirect(route('dashboard.categories.index'))->with('success', trans('admin.success'));
    }

    private function log($id, $description)
    {
        $this->ActivityLogsService->insert([
            'subject_id'   => $id,
            'subject_type' => 'App\Models\Category',
            'description'  => $description,
            'causer_id'    => auth('user')->user()->id,
            'causer_type'  => 'App\Models\User',
            'properties'   => null,
        ]);
    }
}
