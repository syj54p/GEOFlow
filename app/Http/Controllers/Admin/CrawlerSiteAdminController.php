<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\CrawlerMonitoredSite;
use App\Services\GeoFlow\CrawlerMonitor\DomainNormalizer;
use App\Support\AdminWeb;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class CrawlerSiteAdminController extends Controller
{
    public function index(): View
    {
        return view('admin.crawler-monitor.sites', [
            ...$this->page('sites_title'),
            'sites' => CrawlerMonitoredSite::query()->latest('id')->paginate(25),
        ]);
    }

    public function create(Request $request): View
    {
        $prefill = is_string($request->query('primary_domain'))
            ? DomainNormalizer::normalizeSiteDomain($request->query('primary_domain'))
            : null;

        return view('admin.crawler-monitor.site-form', [
            ...$this->page('site_create'),
            'site' => new CrawlerMonitoredSite([
                'status' => CrawlerMonitoredSite::STATUS_ACTIVE,
                'strip_query_params' => true,
                'primary_domain' => $prefill,
            ]),
            'prefilledDomain' => $prefill,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        CrawlerMonitoredSite::query()->create($this->validated($request));

        return redirect()->route('admin.crawler-monitor.sites.index')->with('message', __('admin.crawler_monitor.site_created'));
    }

    public function edit(int $monitoredSiteId): View
    {
        return view('admin.crawler-monitor.site-form', [
            ...$this->page('site_edit'),
            'site' => CrawlerMonitoredSite::query()->findOrFail($monitoredSiteId),
        ]);
    }

    public function update(Request $request, int $monitoredSiteId): RedirectResponse
    {
        $site = CrawlerMonitoredSite::query()->findOrFail($monitoredSiteId);
        $site->update($this->validated($request, $site->id));

        return redirect()->route('admin.crawler-monitor.sites.index')->with('message', __('admin.crawler_monitor.saved'));
    }

    public function destroy(Request $request, int $monitoredSiteId): RedirectResponse
    {
        $request->validate(['confirm_delete' => ['accepted']]);
        CrawlerMonitoredSite::query()->findOrFail($monitoredSiteId)->delete();

        return redirect()->route('admin.crawler-monitor.sites.index')->with('message', __('admin.crawler_monitor.site_deleted'));
    }

    private function validated(Request $request, ?int $ignoreId = null): array
    {
        $validated = $request->validate([
            'customer_name' => ['required', 'string', 'max:120'],
            'primary_domain' => ['required', 'string', 'max:255'],
            'domain_aliases' => ['nullable', 'string', 'max:10000'],
            'strip_query_params' => ['required', 'boolean'],
            'status' => ['required', Rule::in([CrawlerMonitoredSite::STATUS_ACTIVE, CrawlerMonitoredSite::STATUS_PAUSED])],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);
        $primary = DomainNormalizer::normalizeSiteDomain($validated['primary_domain']);
        if ($primary === null) {
            throw ValidationException::withMessages(['primary_domain' => __('admin.crawler_monitor.domain_invalid')]);
        }
        $rawAliases = preg_split('/\r\n|\n|\r/', trim($validated['domain_aliases'] ?? ''), -1, PREG_SPLIT_NO_EMPTY);
        if (count($rawAliases) > 32) {
            throw ValidationException::withMessages(['domain_aliases' => __('admin.crawler_monitor.aliases_limit')]);
        }
        $aliases = [];
        foreach ($rawAliases as $raw) {
            $alias = DomainNormalizer::normalizeSiteDomain($raw);
            if (strlen(trim($raw)) > 255 || $alias === null) {
                throw ValidationException::withMessages(['domain_aliases' => __('admin.crawler_monitor.domain_invalid')]);
            }
            if ($alias !== $primary && ! in_array($alias, $aliases, true)) {
                $aliases[] = $alias;
            }
        }
        $candidates = [$primary, ...$aliases];
        $existing = CrawlerMonitoredSite::query()
            ->when($ignoreId !== null, fn ($query) => $query->where('id', '!=', $ignoreId))
            ->get(['id', 'primary_domain', 'domain_aliases']);
        foreach ($existing as $site) {
            if (array_intersect($candidates, $site->allNormalizedDomains()) !== []) {
                throw ValidationException::withMessages(['primary_domain' => __('admin.crawler_monitor.domain_conflict')]);
            }
        }

        return [...$validated, 'primary_domain' => $primary, 'domain_aliases' => $aliases];
    }

    private function page(string $title): array
    {
        return [
            'pageTitle' => __('admin.crawler_monitor.'.$title),
            'activeMenu' => 'crawler_monitor',
            'adminSiteName' => AdminWeb::siteName(),
        ];
    }
}
