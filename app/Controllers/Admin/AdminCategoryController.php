<?php
/**
 * NexUse — admin category management.
 *
 * MVC layer: Controller.
 * Module owner: Member 4 (admin area), on Member 1's `categories` table.
 */

declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\Auth;
use App\Core\Controller;
use App\Core\Request;
use App\Core\Session;
use App\Models\Category;

class AdminCategoryController extends Controller
{
    public function index(): void
    {
        Auth::requireAdmin();

        $details = Category::details();
        $editId  = Request::queryInt('edit');

        $this->view('admin.categories', [
            'pageTitle'  => 'Categories',
            'navActive'  => 'admin',
            'adminNav'   => 'categories',
            'categories' => array_values($details),
            'details'    => $details,
            // Without JavaScript the Rename link reloads the page with
            // ?edit=ID#category-edit, and the dialog is filled in here.
            'editing'    => $editId !== null ? ($details[$editId] ?? null) : null,
            'errors'     => Session::takeErrors(),
        ]);
    }

    public function store(): void
    {
        Auth::requireAdmin();
        $this->requirePost('/admin/categories');
        $this->verifyCsrf();

        $name  = Request::post('name');
        $error = $this->nameError($name);

        if ($error !== null) {
            // The hash reopens the Add dialog with the error showing.
            $this->redirectWithErrors('/admin/categories#category-add', ['name' => $error]);
        }

        Category::create(['name' => $name, 'slug' => Category::slugify($name)]);

        $this->flash('success', 'Category "' . $name . '" added.');
        $this->redirect('/admin/categories');
    }

    public function update(int $id): void
    {
        Auth::requireAdmin();
        $this->requirePost('/admin/categories');
        $this->verifyCsrf();

        $category = Category::find($id);

        if ($category === null) {
            $this->notFound('That category could not be found.');
        }

        $name = Request::post('name');

        if ($name === $category['name']) {
            $this->flash('info', 'The name was not changed.');
            $this->redirect('/admin/categories');
        }

        $error = $this->nameError($name, $id);

        if ($error !== null) {
            $this->redirectWithErrors('/admin/categories?edit=' . $id . '#category-edit', ['rename' => $error]);
        }

        Category::update($id, ['name' => $name, 'slug' => Category::slugify($name)]);

        $this->flash('success', 'Renamed "' . $category['name'] . '" to "' . $name . '".');
        $this->redirect('/admin/categories');
    }

    /**
     * What is wrong with this name, or null. The same rules for adding and
     * renaming.
     */
    private function nameError(string $name, ?int $ignoreId = null): ?string
    {
        $slug = Category::slugify($name);

        if ($name === '') {
            return 'Enter a category name.';
        }

        if (mb_strlen($name) > 80) {
            return 'Keep the name under 80 characters.';
        }

        if ($slug === '') {
            return 'Use at least one letter or number.';
        }

        if (Category::slugTaken($slug, $ignoreId)) {
            return 'A category with that name already exists.';
        }

        return null;
    }

    public function destroy(int $id): void
    {
        Auth::requireAdmin();
        $this->requirePost('/admin/categories');
        $this->verifyCsrf();

        $category = Category::find($id);

        if ($category === null) {
            $this->notFound('That category could not be found.');
        }

        // Listings keep working: their category_id is set to NULL by the schema.
        Category::delete($id);

        $this->flash('success', 'Category deleted. Listings that used it are now uncategorised.');
        $this->redirect('/admin/categories');
    }
}
