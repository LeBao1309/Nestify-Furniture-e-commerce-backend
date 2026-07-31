<?php

namespace App\Http\Controllers;

use App\Models\Category;
use App\Models\Product;
use Illuminate\Http\Response;

class SeoDiscoveryController extends Controller
{
    public function sitemap(): Response
    {
        $base = rtrim((string) config('app.frontend_url'), '/');
        $urls = collect([['loc' => $base.'/', 'lastmod' => null]])
            ->concat(Category::query()->orderBy('id')->get(['slug', 'updated_at'])->map(fn ($category) => [
                'loc' => $base.'/c/'.$category->slug,
                'lastmod' => $category->updated_at?->toAtomString(),
            ]))
            ->concat(Product::active()->orderBy('id')->get(['slug', 'updated_at'])->map(fn ($product) => [
                'loc' => $base.'/p/'.$product->slug,
                'lastmod' => $product->updated_at?->toAtomString(),
            ]));

        $entries = $urls->map(function (array $url): string {
            $loc = htmlspecialchars($url['loc'], ENT_XML1 | ENT_QUOTES, 'UTF-8');
            $lastmod = $url['lastmod'] ? '<lastmod>'.$url['lastmod'].'</lastmod>' : '';
            return "<url><loc>{$loc}</loc>{$lastmod}</url>";
        })->implode('');

        return response('<?xml version="1.0" encoding="UTF-8"?><urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">'.$entries.'</urlset>', 200)
            ->header('Content-Type', 'application/xml; charset=UTF-8');
    }

    public function robots(): Response
    {
        $frontend = rtrim((string) config('app.frontend_url'), '/');
        $body = "User-agent: *\nAllow: /\nDisallow: /admin\nDisallow: /account\nDisallow: /cart\nDisallow: /checkout\nDisallow: /orders\nSitemap: {$frontend}/sitemap.xml\n";
        return response($body, 200)->header('Content-Type', 'text/plain; charset=UTF-8');
    }
}
