<div class="agent-activity">
<div class="dashboard-overview">
<section class="admin-card" id="agent-insights" tabindex="-1" aria-labelledby="agent-insights-title">
    <div class="dashboard-heading">
        <div><h2 id="agent-insights-title">Agent health</h2><p>Recorded activity by UTC day, including today.</p></div>
        <nav class="dashboard-period" aria-label="Agent date range">
            <?php foreach ([7,30] as $days): ?>
                <a class="btn btn-sm btn-outline" href="/admin/agent-activity?days=<?= $days ?>#agent-insights"<?= ($dashboardDays ?? 7) === $days ? ' aria-current="true"' : '' ?>><?= $days ?> days</a>
            <?php endforeach; ?>
        </nav>
    </div>
    <?php if (($health ?? null) === null): ?>
        <p role="status">Monitoring is temporarily unavailable.</p>
    <?php else: ?>
        <div class="dashboard-insights">
        <?php foreach ($health['surfaces'] as $surface => $metrics): $provider = $health['providers'][$surface]; ?>
            <article class="dashboard-insight">
                <h3><?= $surface === 'support' ? 'Customer support' : 'Enterprise Agent' ?></h3>
                <dl>
                    <div><dt>Runs</dt><dd><?= (int)$metrics['requests'] ?></dd></div>
                    <div><dt>Run errors</dt><dd><?= $metrics['error_percent'] === null ? '—' : e(number_format($metrics['error_percent'], 1) . '%') ?></dd></div>
                    <div><dt>P95 time</dt><dd><?= $metrics['p95_ms'] === null ? '—' : e(number_format($metrics['p95_ms'] / 1000, 2) . ' s') ?></dd></div>
                </dl>
                <p><?= $provider['attempts'] === 0 ? 'No provider attempts traced.' : (int)$provider['failures'] . ' of ' . (int)$provider['attempts'] . ' traced provider attempts failed.' ?></p>
                <?php if ($metrics['requests'] > 0): ?>
                    <details><summary>Run outcomes</summary>
                        <ul>
                            <?php foreach (['model' => 'Model answers', 'fallback' => 'Local responses or fallbacks', 'private_account' => 'Sign-in guidance', 'draft' => 'Generated drafts', 'manual' => 'Manual forms', 'draft_unavailable' => 'Drafts unavailable', 'error' => 'Run errors'] as $key => $label): ?>
                                <?php if ($metrics[$key] > 0): ?><li><?= e($label) ?>: <?= (int)$metrics[$key] ?></li><?php endif; ?>
                            <?php endforeach; ?>
                        </ul>
                    </details>
                <?php endif; ?>
            </article>
        <?php endforeach; ?>
        </div>
        <?php if (!empty($health['provider_details'])): ?>
            <details class="dashboard-providers" id="provider-performance" tabindex="-1">
                <summary>Provider performance by model</summary>
                <p>Attempts include retries. P95 measures a single provider call.</p>
                <ul class="dashboard-provider-list">
                    <?php foreach ($health['provider_details'] as $model): ?>
                        <li>
                            <strong><?= e($model['model']) ?></strong>
                            <span><?= $model['surface'] === 'support' ? 'Customer support' : 'Enterprise Agent' ?>
                                · <?= e(ucfirst($model['provider'])) ?>
                                · <?= e(['tools' => 'With tools', 'plain' => 'Plain request', 'unknown' => 'Request type unrecorded'][$model['mode']]) ?></span>
                            <dl>
                                <div><dt>Attempts</dt><dd><?= (int)$model['attempts'] ?></dd></div>
                                <div><dt>Failed</dt><dd><?= (int)$model['failures'] ?></dd></div>
                                <div><dt>P95 time</dt><dd><?= $model['p95_ms'] === null ? '—' : e(number_format($model['p95_ms'] / 1000, 2) . ' s') ?></dd></div>
                            </dl>
                            <?php if ($model['failure_types']): ?>
                                <ul aria-label="Failure causes">
                                    <?php foreach ($model['failure_types'] as $reason => $count): ?><li><?= e($reason) ?> (<?= (int)$count ?>)</li><?php endforeach; ?>
                                </ul>
                            <?php endif; ?>
                        </li>
                    <?php endforeach; ?>
                </ul>
            </details>
        <?php endif; ?>
        <?php $daily = $health['daily']; $peak = max(array_column($daily, 'runs')); ?>
        <div class="dashboard-chart">
            <h3>Daily agent runs</h3>
            <?php if ($peak === 0): ?>
                <p>No runs recorded in this period.</p>
            <?php else: ?>
                <p>Both agents combined · busiest day: <?= (int)$peak ?> <?= $peak === 1 ? 'run' : 'runs' ?>.</p>
                <div aria-hidden="true">
                    <div class="dashboard-plot">
                    <?php foreach ($daily as $point): ?>
                        <div class="dashboard-bar" style="height:<?= 100 * $point['runs'] / $peak ?>%"><span style="height:<?= $point['runs'] ? 100 * $point['errors'] / $point['runs'] : 0 ?>%"></span></div>
                    <?php endforeach; ?>
                    </div>
                    <div class="dashboard-axis"><span><?= e(array_key_first($daily)) ?></span><span><?= e(array_key_last($daily)) ?></span></div>
                    <div class="dashboard-key"><span>Other outcomes</span><span>Run errors</span></div>
                </div>
                <details><summary>View daily counts</summary>
                    <div class="table-wrap"><table>
                        <thead><tr><th scope="col">Date (UTC)</th><th scope="col">Runs</th><th scope="col">Run errors</th></tr></thead>
                        <tbody><?php foreach (array_reverse($daily, true) as $date => $point): ?>
                            <tr><th scope="row"><?= e($date) ?></th><td><?= (int)$point['runs'] ?></td><td><?= (int)$point['errors'] ?></td></tr>
                        <?php endforeach; ?></tbody>
                    </table></div>
                </details>
            <?php endif; ?>
        </div>
        <p class="dashboard-telemetry-note">Snapshot: <time datetime="<?= e(gmdate('c', $health['as_of'])) ?>"><?= e(gmdate('M j, H:i', $health['as_of'])) ?> UTC</time>. Refresh to update. P95 is the time within which 95% of recorded runs finished. A failed provider attempt may recover or fall back. <a href="#agent-traces-title">Inspect recent traces</a>.</p>
    <?php endif; ?>
</section>
</div>
<details class="agent-diagnostics">
    <summary>Last 24 hours and recent runs</summary>
    <div class="agent-workspace__rail">
    <section class="admin-card agent-workspace__panel" aria-labelledby="agent-health-title">
        <h3 id="agent-health-title" tabindex="-1">Agent activity</h3>
        <p><?= !empty($modelConfig['configured']) ? 'Model configured' : 'No API key' ?> · <?= e($modelConfig['model'] ?? 'gemma-4-31b-it') ?></p>
        <p>Last 24 hours. P95 is the time within which 95% of recorded runs finished.</p>
        <?php if (!is_array($agentMonitoring ?? null)): ?>
            <p role="status">Activity is temporarily unavailable.</p>
        <?php else: ?>
            <?php foreach (['support' => 'Customer support', 'admin' => 'Owner agent'] as $surface => $label): $row = $agentMonitoring[$surface]; ?>
                <div class="agent-workspace__metric">
                    <h4><?= e($label) ?></h4>
                    <dl>
                        <div><dt>Runs</dt><dd><?= (int)$row['requests'] ?></dd></div>
                        <div><dt>Error rate</dt><dd><?= $row['error_percent'] === null ? '—' : e(number_format($row['error_percent'], 1) . '%') ?></dd></div>
                        <div><dt>P95 time</dt><dd><?= $row['p95_ms'] === null ? '—' : e(number_format($row['p95_ms'] / 1000, 2) . ' s') ?></dd></div>
                    </dl>
                </div>
            <?php endforeach; ?>
            <p>Owner drafts: <?= (int)$agentMonitoring['admin']['draft'] ?> generated · <?= (int)$agentMonitoring['admin']['manual'] ?> manual · <?= (int)$agentMonitoring['admin']['draft_unavailable'] ?> unavailable</p>
        <?php endif; ?>
    </section>
    <section class="admin-card agent-workspace__panel" aria-labelledby="agent-traces-title" data-agent-traces>
        <h3 id="agent-traces-title" tabindex="-1">Recent agent runs</h3>
        <p>Inspect the latest 12 traced runs. A failed provider attempt can still produce a response through retry or fallback.</p>
        <?php if (!is_array($agentTraces ?? null)): ?>
            <p role="status">Recent traces are temporarily unavailable.</p>
        <?php elseif (empty($agentTraces)): ?>
            <p>No traced runs yet.</p>
        <?php else: ?>
            <div class="agent-trace-filters" data-trace-filters hidden>
                <label>Agent
                    <select data-trace-surface>
                        <option value="">Both agents</option>
                        <option value="support">Customer support</option>
                        <option value="admin">Enterprise Agent</option>
                    </select>
                </label>
                <label>Show
                    <select data-trace-result>
                        <option value="">All recent runs</option>
                        <option value="provider">Runs with a failed provider attempt</option>
                        <option value="error">Failed runs</option>
                    </select>
                </label>
                <p role="status" data-trace-count></p>
            </div>
        <?php endif; ?>
        <?php foreach ($agentTraces ?? [] as $run):
            $meta = $run['meta'];
            $providerFailed = false;
            foreach ($meta['steps'] ?? [] as $step) {
                if (($step['kind'] ?? '') === 'provider' && \App\Services\AgentRunTrace::providerFailed((string)($step['outcome'] ?? ''))) {
                    $providerFailed = true;
                    break;
                }
            }
            $recordedAt = strtotime((string)($run['created_at'] ?? ''));
            ?>
            <details class="agent-trace" data-surface="<?= e($meta['surface'] ?? '') ?>" data-outcome="<?= e($meta['outcome'] ?? '') ?>" data-provider-failed="<?= $providerFailed ? 'yes' : 'no' ?>">
                <summary>
                    <?= ($meta['surface'] ?? '') === 'support' ? 'Support' : 'Enterprise' ?> · <?= e(str_replace('_', ' ', $meta['outcome'] ?? '')) ?> · <?= (int)($meta['duration_ms'] ?? 0) ?> ms
                    <?php if ($recordedAt !== false || $providerFailed): ?>
                        <span class="agent-trace-summary">
                            <?php if ($recordedAt !== false): ?><time datetime="<?= e(gmdate('c', $recordedAt)) ?>"><?= e(gmdate('M j, H:i', $recordedAt)) ?> UTC</time><?php endif; ?>
                            <?php if ($providerFailed): ?><?= $recordedAt !== false ? ' · ' : '' ?>Provider attempt failed<?php endif; ?>
                        </span>
                    <?php endif; ?>
                </summary>
                <p>Trace <code><?= e($meta['trace_id']) ?></code></p>
                <?php if (empty($meta['steps'])): ?><p>No provider or tool call.</p><?php endif; ?>
                <?php foreach ($meta['steps'] ?? [] as $step): ?>
                    <p><?= e($step['kind']) ?>: <?= e($step['name']) ?>
                        <?= isset($step['model']) ? e($step['model']) : '' ?>
                        <?= ($step['mode'] ?? '') === 'tools' ? '· With tools' : (($step['mode'] ?? '') === 'plain' ? '· Plain request' : '') ?>
                        <?= !empty($step['status']) ? 'HTTP ' . (int)$step['status'] : '' ?>
                        · <?= e(str_replace('_', ' ', $step['outcome'])) ?> · <?= (int)$step['duration_ms'] ?> ms
                    </p>
                <?php endforeach; ?>
            </details>
        <?php endforeach; ?>
    </section>
    </div>
</details>
<details class="agent-guide">
    <summary id="agent-guide">Agent guide</summary>
    <div class="agent-guide__content">
        <div>
            <h3>Connect the model</h3>
            <p>Both chats use <a href="/admin/integrations#model-settings">Model settings</a>. Enter the model ID, its matching key and an OpenAI-compatible base such as <code>https://api.openai.com/v1</code>. A full Chat Completions URL also works. For Google, choose the native models URL or its <code>/v1beta/openai</code> base.</p>
            <p>Save, then <a href="/admin/integrations#test-ai">verify text and tools</a>. Try a greeting and ask for current consultation fees. Open <a href="#agent-traces-title">Recent runs</a> to check the provider result and tool call. HTTP 503 means the provider was unavailable. Retry later. Reports remain available independently.</p>
        </div>
        <div>
            <h3>Check who can read what</h3>
            <p>On Support, visitors can search public pages and signed-in customers can find their own service links. In Enterprise Agent you can also read report totals and programme drafts. Supported browsers discover these WebMCP tools automatically. Access is checked again on every call.</p>
            <h3>Connect a trusted MCP client</h3>
            <p>Use Streamable HTTP at <code><?= e(\App\Services\SeoService::publicUrl('/mcp')) ?></code>. In a private server terminal, issue a seven-day public read grant with <code>./bapXcms mcp:grants issue Client 7</code>. Use <code>issue-owner-reports</code> instead only for a client approved to see private reports and draft summaries.</p>
            <p>Store the one-time bearer token in the client’s secret manager. Check <code>tools/list</code> and test <code>published_practitioners</code> with <code>{}</code>. Find the grant ID with <code>./bapXcms mcp:grants list</code>. Remove access using <code>./bapXcms mcp:grants revoke ID</code>. Never paste tokens into chat.</p>
        </div>
    </div>
</details>
</div>
<script src="/assets/agent-traces.js?v=<?= filemtime(__DIR__ . '/../../assets/agent-traces.js') ?>" defer></script>
