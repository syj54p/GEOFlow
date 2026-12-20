<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\CrawlerServer;
use App\Services\GeoFlow\CrawlerMonitor\CrawlerDeploymentTemplateService;
use App\Support\AdminWeb;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class CrawlerServerAdminController extends Controller
{
    public function __construct(private readonly CrawlerDeploymentTemplateService $templates) {}

    public function index(): View
    {
        return view('admin.crawler-monitor.servers', [
            ...$this->page('servers_title'),
            'servers' => CrawlerServer::query()->select([
                'id', 'server_code', 'name', 'environment', 'ip_hint', 'token_prefix', 'status',
                'last_seen_at', 'total_events_ingested',
            ])->latest('id')->paginate(25),
        ]);
    }

    public function create(): View
    {
        return view('admin.crawler-monitor.server-form', [
            ...$this->page('server_create'),
            'server' => new CrawlerServer(['environment' => 'linux_baota', 'status' => CrawlerServer::STATUS_ACTIVE]),
        ]);
    }

    public function store(Request $request): Response
    {
        if (is_string($request->input('server_code'))) {
            $request->merge(['server_code' => strtolower(trim($request->input('server_code')))]);
        }
        $validated = $request->validate([
            'server_code' => ['required', 'string', 'max:64', 'regex:/^[a-z0-9][a-z0-9._-]*$/i', 'unique:crawler_servers,server_code'],
            ...$this->rules(),
        ]);
        $issued = CrawlerServer::generateIngestToken();
        $server = CrawlerServer::query()->create([
            ...$validated,
            'server_code' => strtolower($validated['server_code']),
            'ingest_token_hash' => $issued['token_hash'],
            'token_prefix' => $issued['token_prefix'],
        ]);

        return $this->deploymentResponse($server, $issued['plain_token']);
    }

    public function edit(int $serverId): View
    {
        return view('admin.crawler-monitor.server-form', [
            ...$this->page('server_edit'),
            'server' => CrawlerServer::query()->findOrFail($serverId),
        ]);
    }

    public function update(Request $request, int $serverId): RedirectResponse
    {
        $server = CrawlerServer::query()->findOrFail($serverId);
        $server->update($request->validate($this->rules()));

        return redirect()->route('admin.crawler-monitor.servers.index')->with('message', __('admin.crawler_monitor.saved'));
    }

    public function deployment(int $serverId): Response
    {
        return $this->deploymentResponse(CrawlerServer::query()->findOrFail($serverId));
    }

    public function rotate(Request $request, int $serverId): Response
    {
        $request->validate(['confirm_rotation' => ['accepted']]);
        $server = CrawlerServer::query()->findOrFail($serverId);
        $issued = CrawlerServer::generateIngestToken();
        $server->update([
            'ingest_token_hash' => $issued['token_hash'],
            'token_prefix' => $issued['token_prefix'],
        ]);

        return $this->deploymentResponse($server, $issued['plain_token']);
    }

    private function deploymentResponse(CrawlerServer $server, ?string $plainToken = null): Response
    {
        return response()->view('admin.crawler-monitor.deployment', [
            ...$this->page('deployment_title'),
            'server' => $server,
            'plainToken' => $plainToken,
            'bundle' => $this->templates->buildBundle($server, $plainToken),
        ])->withHeaders([
            'Cache-Control' => 'private, no-store, max-age=0',
            'Pragma' => 'no-cache',
            'Referrer-Policy' => 'no-referrer',
        ]);
    }

    private function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:120'],
            'environment' => ['required', 'string', Rule::in(CrawlerServer::ENVIRONMENTS)],
            'status' => ['required', Rule::in([CrawlerServer::STATUS_ACTIVE, CrawlerServer::STATUS_DISABLED])],
            'ip_hint' => ['nullable', 'string', 'max:64'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ];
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
