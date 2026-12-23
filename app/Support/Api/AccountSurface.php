<?php

namespace App\Support\Api;

use App\Services\Api\AccountManagement;
use App\Services\Api\AccountRollout;
use Illuminate\Routing\Route;
use LogicException;

/** Route aliases share an implementation. Presence here never grants access. */
final class AccountSurface
{
    /**
     * Upstream admin routes intentionally removed in the private fork (AdminWelcome popup).
     *
     * @var list<string>
     */
    public const FORK_REMOVED = [
        'welcome.dismiss',
    ];

    /**
     * Private-fork admin routes intentionally kept GUI/direct-API only (no CLI/Skill adapter yet).
     * Listing them here preserves truthful remote coverage and keeps upstream's 457/511 parity index intact.
     *
     * @var list<string>
     */
    public const FORK_GUI_ONLY = [
        'article-diagnosis.batch-quick-assess',
        'article-diagnosis.history',
        'article-diagnosis.latest',
        'article-diagnosis.run',
        'articles.ai-quality.optimization.geo-tier',
        'articles.ai-quality.optimization.geo-tiers',
        'brand-monitor.index',
        'brand-monitor.keywords.destroy',
        'brand-monitor.keywords.index',
        'brand-monitor.keywords.store',
        'brand-monitor.platforms.index',
        'brand-monitor.platforms.update',
        'brand-monitor.sentiment',
        'brand-monitor.sources',
        'brand-monitor.visibility',
        'brand-monitor.visibility.refresh',
        'citation-verifications.create-tasks',
        'citation-verifications.delete',
        'citation-verifications.index',
        'citation-verifications.retry',
        'citation-verifications.show',
        'citation-verifications.stats',
        'citation-verifications.verify',
        'citation-verifications.verify-all',
        'content-factory.article.generate-schema',
        'content-factory.article.progress',
        'content-factory.stages',
        'content-factory.task.distribution',
        'content-templates.apply',
        'content-templates.batch.toggle',
        'content-templates.create',
        'content-templates.delete',
        'content-templates.edit',
        'content-templates.index',
        'content-templates.recommend',
        'content-templates.render-prompt',
        'content-templates.reorder',
        'content-templates.show',
        'content-templates.store',
        'content-templates.update',
        'content-templates.validate-quality',
        'crawler-monitor.export',
        'crawler-monitor.index',
        'crawler-monitor.servers.create',
        'crawler-monitor.servers.deployment',
        'crawler-monitor.servers.edit',
        'crawler-monitor.servers.index',
        'crawler-monitor.servers.rotate',
        'crawler-monitor.servers.store',
        'crawler-monitor.servers.update',
        'crawler-monitor.sites.create',
        'crawler-monitor.sites.destroy',
        'crawler-monitor.sites.edit',
        'crawler-monitor.sites.index',
        'crawler-monitor.sites.store',
        'crawler-monitor.sites.update',
        'crawler-monitor.unmatched',
        'geo-diagnosis.dashboard',
        'geo-diagnosis.index',
        'geo-diagnosis.settings.index',
        'geo-diagnosis.settings.show',
        'geo-diagnosis.settings.update',
        'geo-diagnosis.sites',
        'geo-inflow.actions',
        'geo-inflow.article.action',
        'geo-inflow.article.evaluate',
        'geo-inflow.dashboard',
        'geo-inflow.index',
        'geo-inflow.task.evaluate',
        'geo-knowledge.apply-suggestion',
        'geo-knowledge.create',
        'geo-knowledge.delete',
        'geo-knowledge.edit',
        'geo-knowledge.index',
        'geo-knowledge.show',
        'geo-knowledge.store',
        'geo-knowledge.suggestions',
        'geo-knowledge.update',
        'geo-verification-reports.batch.generate',
        'geo-verification-reports.delete',
        'geo-verification-reports.export',
        'geo-verification-reports.generate',
        'geo-verification-reports.index',
        'geo-verification-reports.show',
        'keyword-libraries.expand.preview',
        'keyword-libraries.expand.store',
        'local-entities.archive',
        'local-entities.audit',
        'local-entities.confirmations',
        'local-entities.create',
        'local-entities.delete',
        'local-entities.edit',
        'local-entities.index',
        'local-entities.publish',
        'local-entities.rollback',
        'local-entities.show',
        'local-entities.store',
        'local-entities.update',
    ];

    private const ADAPTERS = [
        'entry' => 'account.session',
        'login' => 'account.info',
        'login.attempt' => 'account.login',
        'logout' => 'account.logout',
        'account.browser-clients.destroy' => 'browser-clients.revoke',
        'account.browser-clients.index' => 'browser-clients.list',
        'account.password.update' => 'account.password.update',
        'account.profile.update' => 'account.profile.update',
        'account.show' => 'account.show',
        'locale.switch' => 'account.locale.update',
        'recent.index' => 'account.recent.list',
        'welcome.dismiss' => 'account.welcome.dismiss',
        'projects.create' => 'projects.options',
        'projects.edit' => 'projects.get projects.options',
        'projects.index' => 'projects.index projects.list',
        'projects.members.destroy' => 'members.remove',
        'projects.members.quick-client' => 'members.quick-client',
        'projects.members.store' => 'members.add',
        'projects.members.update' => 'members.export',
        'projects.show' => 'projects.get members.list',
        'projects.store' => 'projects.create',
        'projects.toggle-status' => 'projects.archive projects.restore',
        'projects.update' => 'projects.update',
        'tasks.batch' => 'tasks.enqueue tasks.stop',
        'tasks.create' => 'tasks.options regions.search',
        'tasks.delete' => 'tasks.delete',
        'tasks.edit' => 'tasks.show tasks.form tasks.options',
        'tasks.health' => 'tasks.health',
        'tasks.index' => 'tasks.list tasks.trash',
        'tasks.jobs' => 'tasks.jobs',
        'tasks.restore' => 'tasks.restore',
        'tasks.store' => 'tasks.create topics.create',
        'tasks.title-readiness' => 'tasks.readiness',
        'tasks.toggle-status' => 'tasks.start tasks.stop',
        'tasks.update' => 'tasks.update tasks.edit topics.edit',
        'tasks.workers' => 'tasks.workers',
        'lead-forms.create' => 'lead-forms.create-schema',
        'lead-forms.delete' => 'lead-forms.delete',
        'lead-forms.edit' => 'lead-forms.show lead-forms.edit-schema',
        'lead-forms.index' => 'lead-forms.list',
        'lead-forms.store' => 'lead-forms.create',
        'lead-forms.toggle-status' => 'lead-forms.status.update',
        'lead-forms.update' => 'lead-forms.update',
        'leads.export' => 'leads.export',
        'leads.index' => 'leads.list',
        'leads.show' => 'leads.show',
        'leads.update' => 'leads.update',
        'articles.ai-quality.optimization.apply' => 'optimization.apply',
        'articles.ai-quality.optimization.cancel' => 'optimization.cancel',
        'articles.ai-quality.optimization.candidate' => 'optimization.candidate',
        'articles.ai-quality.optimization.rollback' => 'optimization.rollback',
        'articles.ai-quality.optimization.store' => 'optimization.start optimization.status',
    ];

    private const SPECIAL = [
        'account.session' => 'account whoami', 'account.info' => 'account info', 'account.login' => 'login --permission-set account', 'account.logout' => 'account logout',
        'projects.list' => 'account project list', 'regions.search' => 'account region search', 'tasks.list' => 'account task list', 'tasks.show' => 'account task get',
        'tasks.update' => 'account task update', 'tasks.enqueue' => 'account task enqueue', 'leads.export' => 'account leads export',
    ];

    public static function mapping(): array
    {
        $mapping = [];
        foreach (self::ADAPTERS as $name => $ops) {
            $mapping[$name] = explode(' ', $ops);
        }
        foreach (ContentCatalog::definitions() as $op => $spec) {
            ContentCatalog::route($spec);
            $mapping[$spec['name']][] = $op;
        }
        foreach (GovernanceCatalog::RETIRED as $name) {
            $mapping[$name] = [];
        }
        ksort($mapping);

        return $mapping;
    }

    public static function index(array $mapping): array
    {
        $modes = array_fill_keys(AccountManagement::READS, 'read') + array_fill_keys(AccountManagement::WRITES, 'preview_required');
        foreach (ContentCatalog::definitions() as $op => $spec) {
            $modes[$op] = $spec['method'] === 'GET' ? 'read' : 'preview_required';
        }
        $modes += array_fill_keys(['regions.search', 'projects.list', 'tasks.list', 'tasks.show'], 'read')
             + array_fill_keys(['tasks.update', 'tasks.enqueue'], 'preview_required')
             + array_fill_keys(['account.session', 'account.info', 'account.login', 'account.logout'], 'session');
        $ops = [];
        foreach ($mapping as $name => $actions) {
            foreach ($actions as $op) {
                $domain = AccountRollout::domain($op);
                if ($domain === '' || ! isset($modes[$op])) {
                    throw new LogicException("Unmapped account action: $op");
                }
                $ops[$op] ??= ['domain' => $domain, 'mode' => $modes[$op], 'cli' => self::SPECIAL[$op] ?? 'account manage '.$op, 'routes' => []];
                $ops[$op]['routes'][] = 'admin.'.$name;
            }
        }
        if (array_diff_key($modes, $ops)) {
            throw new LogicException('Orphan account actions: '.implode(',', array_keys(array_diff_key($modes, $ops))));
        }
        ksort($ops);

        return $ops;
    }

    public static function route(Route $route, array $mapping): array
    {
        $name = substr($route->getName(), 6);
        $guards = array_values(array_filter($route->gatherMiddleware(), fn ($m) => str_starts_with($m, 'admin.') || str_starts_with($m, 'throttle:')));
        if (! array_key_exists($name, $mapping)) {
            if (in_array($name, self::FORK_GUI_ONLY, true)) {
                return ['remote_coverage' => 'gui_only', 'account_operations' => [], 'guards' => $guards];
            }

            throw new LogicException("No account mapping for admin.$name");
        }
        $retired = in_array($name, GovernanceCatalog::RETIRED, true);
        if ($retired !== str_ends_with($route->getActionName(), '@retired')) {
            throw new LogicException("Retirement mismatch for admin.$name");
        }

        return ['remote_coverage' => $retired ? 'retired' : ($name === 'tasks.batch' ? 'per_target' : 'mapped'), 'account_operations' => $mapping[$name], 'guards' => $guards];
    }
}
