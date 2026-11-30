<?php

namespace App\Http\Middleware;

use App\Models\Category;
use App\Models\Redirect;
use Closure;
use Illuminate\Http\Request;

class ContentWorkspace
{
    public function handle(Request $request, Closure $next)
    {
        if ($request->path() === '/') {
            $response = $next($request);
            if ($request->is('admin', 'admin/*', 'private/*')) {
                $response->headers->set('X-Robots-Tag', 'noindex, nofollow');
            }

            return $response;
        }
        $categories = Category::orderBy('id')->get();
        config(['website.categories' => $categories->pluck('slug')->all()]);
        foreach (config('website.locales') as $locale) {
            app('translator')->get('home', [], $locale);
            app('translator')->addLines($categories->mapWithKeys(fn (Category $category) => ['*.'.$category->slug => $category->translations[$locale]['title'] ?? $category->slug])->all(), $locale);
        }
        if ($request->isMethod('GET') || $request->isMethod('HEAD')) {
            $path = '/'.$request->path();
            if ($redirect = Redirect::where('source', $path)->first()) {
                return redirect($redirect->destination, $redirect->status);
            }
        }

        return $next($request);
    }
}
