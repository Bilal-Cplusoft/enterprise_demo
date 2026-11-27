<?php

declare(strict_types=1);

namespace Drupal\apex_rfp\Controller;

use Drupal\Component\Utility\Html;
use Drupal\Core\Controller\ControllerBase;
use Drupal\Core\Render\Markup;
use Drupal\node\Entity\Node;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

class PortalController extends ControllerBase {

  private function loadNodes(string $bundle, bool $publishedOnly = TRUE): array {
    $query = $this->entityTypeManager()->getStorage('node')->getQuery()
      ->accessCheck(TRUE)
      ->condition('type', $bundle)
      ->sort('nid', 'ASC');
    if ($publishedOnly) {
      $query->condition('status', 1);
    }
    $nids = $query->execute();
    return $nids ? Node::loadMultiple($nids) : [];
  }

  private function termName(?Node $node, string $field): string {
    if (!$node || !$node->hasField($field) || $node->get($field)->isEmpty()) {
      return '';
    }
    $entity = $node->get($field)->entity;
    return $entity ? (string) $entity->label() : '';
  }

  private function fieldVal(Node $node, string $field, string $default = ''): string {
    if (!$node->hasField($field) || $node->get($field)->isEmpty()) {
      return $default;
    }
    return (string) $node->get($field)->value;
  }

  public function overview(Request $request): array {
    $allUnits = $this->loadNodes('business_unit', FALSE);
    $publishedUnits = array_filter($allUnits, fn(Node $n) => $n->isPublished());
    $controls = $this->loadNodes('governance_control', TRUE);
    $briefs = $this->loadNodes('executive_brief', TRUE);

    $sectorFilter = trim((string) $request->query->get('sector', ''));
    $sectors = [];
    foreach ($allUnits as $unit) {
      $sec = $this->termName($unit, 'field_sector');
      if ($sec !== '') {
        $sectors[$sec] = $sec;
      }
    }
    ksort($sectors);

    $filteredUnits = array_filter($allUnits, function (Node $unit) use ($sectorFilter) {
      if ($sectorFilter === '') {
        return TRUE;
      }
      return $this->termName($unit, 'field_sector') === $sectorFilter;
    });

    $totalScore = 0;
    $coreCount = 0;
    $domainTotals = [];
    foreach ($controls as $c) {
      $score = (int) $this->fieldVal($c, 'field_score', '90');
      $totalScore += $score;
      if ($this->fieldVal($c, 'field_implementation_mode') === 'Native Platform') {
        $coreCount++;
      }
      $dom = $this->termName($c, 'field_control_domain') ?: 'Operations';
      $domainTotals[$dom][] = $score;
    }
    $avgScore = count($controls) ? round($totalScore / count($controls), 1) : 92.0;
    $corePct = count($controls) ? (int) round(($coreCount / count($controls)) * 100) : 75;
    $extPct = max(0, 100 - $corePct);
    $pubPct = count($allUnits) ? (int) round((count($publishedUnits) / count($allUnits)) * 100) : 100;
    $revPct = max(0, 100 - $pubPct);

    $barRows = '';
    foreach ($domainTotals as $dom => $scores) {
      $avg = round(array_sum($scores) / count($scores), 1);
      $barRows .= '<tr>'
        . '<td class="ax-dist-label">' . Html::escape($dom) . '</td>'
        . '<td><div class="ax-dist-track"><div class="ax-dist-fill" style="width:' . $avg . '%">' . count($scores) . ' active</div></div></td>'
        . '<td class="ax-dist-pct">' . $avg . '%</td>'
        . '</tr>';
    }

    $unitRows = '';
    foreach ($filteredUnits as $unit) {
      $title = Html::escape($unit->label());
      $url = Html::escape($unit->toUrl()->toString());
      $sec = Html::escape($this->termName($unit, 'field_sector'));
      $portal = Html::escape($this->fieldVal($unit, 'field_portal_type'));
      $m1v = Html::escape($this->fieldVal($unit, 'field_metric_one_value'));
      $m1l = Html::escape($this->fieldVal($unit, 'field_metric_one_label'));
      $sla = Html::escape($this->fieldVal($unit, 'field_uptime_sla'));
      $statusBadge = $unit->isPublished()
        ? '<span class="ax-badge ax-badge-green">Active</span>'
        : '<span class="ax-badge ax-badge-amber">In Review</span>';

      $unitRows .= '<tr>'
        . '<td><a class="ax-asset-title" href="' . $url . '">' . $title . '</a><span class="ax-asset-sub">' . $portal . '</span></td>'
        . '<td><span class="ax-badge ax-badge-blue">' . $sec . '</span></td>'
        . '<td><strong>' . $m1v . '</strong> <span class="ax-asset-sub">' . $m1l . '</span></td>'
        . '<td><strong>' . $sla . '</strong></td>'
        . '<td>' . $statusBadge . '</td>'
        . '<td style="text-align:right;"><a class="ax-btn ax-btn-outline ax-btn-sm" href="' . $url . '">Open</a></td>'
        . '</tr>';
    }

    $secOptions = '<option value="">All Business Sectors</option>';
    foreach ($sectors as $sec) {
      $sel = ($sec === $sectorFilter) ? ' selected' : '';
      $secOptions .= '<option value="' . Html::escape($sec) . '"' . $sel . '>' . Html::escape($sec) . '</option>';
    }

    $html = '<div class="ax-page-head">'
      . '<h1 class="ax-page-title">Workspace Dashboard</h1>'
      . '<div style="display:flex;gap:8px;">'
      . '<a class="ax-btn ax-btn-outline ax-btn-sm" href="/analytics">Full Analytics</a>'
      . '<a class="ax-btn ax-btn-primary ax-btn-sm" href="/governance/export">Export Governance CSV</a>'
      . '</div>'
      . '</div>'
      . '<form method="get" class="ax-toolbar-pills">'
      . '<select class="ax-pill-select" name="sector" onchange="this.form.submit()">' . $secOptions . '</select>'
      . '<span class="ax-pill-select" style="cursor:default;">FY 2026 · Q4 Operations</span>'
      . '<span class="ax-pill-select" style="cursor:default;">All Regions (19 Locales)</span>'
      . '</form>'
      . '<div class="ax-section-eyebrow">WORKSPACE SNAPSHOT</div>'
      . '<div class="ax-two-metrics">'
      . '<div class="ax-card">'
      . '<div class="ax-card-head"><div><div class="ax-card-kicker">DIVISION PORTALS</div><div class="ax-card-desc">Customer, partner, and employee experiences across operating units</div></div><span class="ax-badge ax-badge-slate">Global Fleet</span></div>'
      . '<div class="ax-big-stat">' . count($allUnits) . ' regional business portals</div>'
      . '<div class="ax-delta-up">' . count($publishedUnits) . ' active in production · ' . (count($allUnits) - count($publishedUnits)) . ' pending editorial sign-off</div>'
      . '<div class="ax-card-substats"><span><strong>6</strong> Operating Sectors</span><span><strong>10</strong> Shared Modules</span><span><strong>99.98%</strong> Avg Availability</span></div>'
      . '</div>'
      . '<div class="ax-card">'
      . '<div class="ax-card-head"><div><div class="ax-card-kicker">OPERATIONAL CONTROLS &amp; POLICIES</div><div class="ax-card-desc">Security, accessibility, localization, and workflow governance</div></div><span class="ax-badge ax-badge-green">' . $avgScore . '% Health</span></div>'
      . '<div class="ax-big-stat">' . count($controls) . ' enterprise controls</div>'
      . '<div class="ax-delta-up">' . $corePct . '% enforced via native platform policies</div>'
      . '<div class="ax-card-substats"><span><strong>' . count($briefs) . '</strong> Policy Briefs</span><span><strong>3</strong> Approval Roles</span><span><strong>100%</strong> Audit Trail</span></div>'
      . '</div>'
      . '</div>'
      . '<div class="ax-section-eyebrow">CAPABILITY &amp; ADOPTION DISTRIBUTION</div>'
      . '<div class="ax-card">'
      . '<div class="ax-card-head"><div><div class="ax-card-kicker">DOMAIN ADOPTION ANALYSIS</div><div class="ax-card-desc">Measured utilization and policy compliance across enterprise platform domains</div></div><a class="ax-btn ax-btn-outline ax-btn-sm" href="/governance">View Controls</a></div>'
      . '<table class="ax-dist-table">'
      . '<thead><tr><th>Operational Domain</th><th>Adoption &amp; Coverage</th><th style="text-align:right;">Score</th></tr></thead>'
      . '<tbody>' . $barRows . '</tbody>'
      . '</table>'
      . '</div>'
      . '<div class="ax-section-eyebrow">ENGAGEMENT TELEMETRY &amp; GOVERNANCE SPLIT</div>'
      . '<div class="ax-analytics-grid">'
      . '<div class="ax-card">'
      . '<div class="ax-card-head"><div><div class="ax-card-kicker">WORKPLACE &amp; PARTNER TRAFFIC</div><div class="ax-card-desc">Monthly active usage across global business portals</div></div><span class="ax-badge ax-badge-slate">Last 6 Months</span></div>'
      . '<div class="ax-mini-kpis">'
      . '<div class="ax-mini-kpi"><span>Active Users</span><strong>5.5M</strong><em>+18.4%</em></div>'
      . '<div class="ax-mini-kpi"><span>Availability</span><strong>99.98%</strong><em>Measured</em></div>'
      . '<div class="ax-mini-kpi"><span>Avg Response</span><strong>140ms</strong><em>Edge Cached</em></div>'
      . '<div class="ax-mini-kpi"><span>Self-Service</span><strong>91.2%</strong><em>+12.0%</em></div>'
      . '</div>'
      . '<svg viewBox="0 0 540 150" width="100%" height="150" aria-label="Traffic Trend Chart">'
      . '<line x1="30" y1="20" x2="520" y2="20" stroke="#e7e7ed" stroke-dasharray="3 3"/>'
      . '<line x1="30" y1="60" x2="520" y2="60" stroke="#e7e7ed" stroke-dasharray="3 3"/>'
      . '<line x1="30" y1="100" x2="520" y2="100" stroke="#e7e7ed" stroke-dasharray="3 3"/>'
      . '<line x1="30" y1="130" x2="520" y2="130" stroke="#cdcdd8"/>'
      . '<polyline fill="none" stroke="#0b5fff" stroke-width="2.5" points="40,108 135,92 230,78 325,65 420,42 510,24"/>'
      . '<circle cx="40" cy="108" r="3.5" fill="#0b5fff"/><circle cx="135" cy="92" r="3.5" fill="#0b5fff"/><circle cx="230" cy="78" r="3.5" fill="#0b5fff"/>'
      . '<circle cx="325" cy="65" r="3.5" fill="#0b5fff"/><circle cx="420" cy="42" r="3.5" fill="#0b5fff"/><circle cx="510" cy="24" r="3.5" fill="#0b5fff"/>'
      . '<text x="40" y="145" font-size="10" fill="#6b6c7e" text-anchor="middle">Jun</text>'
      . '<text x="135" y="145" font-size="10" fill="#6b6c7e" text-anchor="middle">Jul</text>'
      . '<text x="230" y="145" font-size="10" fill="#6b6c7e" text-anchor="middle">Aug</text>'
      . '<text x="325" y="145" font-size="10" fill="#6b6c7e" text-anchor="middle">Sep</text>'
      . '<text x="420" y="145" font-size="10" fill="#6b6c7e" text-anchor="middle">Oct</text>'
      . '<text x="510" y="145" font-size="10" fill="#6b6c7e" text-anchor="middle">Nov</text>'
      . '</svg>'
      . '</div>'
      . '<div class="ax-card">'
      . '<div class="ax-card-head"><div><div class="ax-card-kicker">CHANNEL &amp; WORKFLOW DISTRIBUTION</div><div class="ax-card-desc">Architecture delivery vs editorial publishing state</div></div><span class="ax-badge ax-badge-blue">Live Metrics</span></div>'
      . '<div class="ax-donuts-wrap">'
      . '<div class="ax-donut-box">'
      . '<div class="ax-donut-title">Control Execution</div>'
      . '<svg viewBox="0 0 36 36" width="112" height="112">'
      . '<circle cx="18" cy="18" r="15.915" fill="none" stroke="#ffb469" stroke-width="5"></circle>'
      . '<circle cx="18" cy="18" r="15.915" fill="none" stroke="#0b5fff" stroke-width="5" stroke-dasharray="' . $corePct . ' ' . $extPct . '" stroke-dashoffset="25"></circle>'
      . '<text x="18" y="19.5" text-anchor="middle" font-size="5.5" font-weight="700" fill="#272833">' . $corePct . '%</text>'
      . '</svg>'
      . '<div class="ax-donut-legend">'
      . '<div class="ax-legend-row"><span class="ax-swatch" style="background:#0b5fff;"></span><span>Native Core (' . $corePct . '%)</span></div>'
      . '<div class="ax-legend-row"><span class="ax-swatch" style="background:#ffb469;"></span><span>Custom API (' . $extPct . '%)</span></div>'
      . '</div>'
      . '</div>'
      . '<div class="ax-donut-box">'
      . '<div class="ax-donut-title">Portal Lifecycle</div>'
      . '<svg viewBox="0 0 36 36" width="112" height="112">'
      . '<circle cx="18" cy="18" r="15.915" fill="none" stroke="#f59e0b" stroke-width="5"></circle>'
      . '<circle cx="18" cy="18" r="15.915" fill="none" stroke="#287d3c" stroke-width="5" stroke-dasharray="' . $pubPct . ' ' . $revPct . '" stroke-dashoffset="25"></circle>'
      . '<text x="18" y="19.5" text-anchor="middle" font-size="5.5" font-weight="700" fill="#272833">' . count($publishedUnits) . '/' . count($allUnits) . '</text>'
      . '</svg>'
      . '<div class="ax-donut-legend">'
      . '<div class="ax-legend-row"><span class="ax-swatch" style="background:#287d3c;"></span><span>Active (' . count($publishedUnits) . ')</span></div>'
      . '<div class="ax-legend-row"><span class="ax-swatch" style="background:#f59e0b;"></span><span>In Review (' . (count($allUnits) - count($publishedUnits)) . ')</span></div>'
      . '</div>'
      . '</div>'
      . '</div>'
      . '</div>'
      . '</div>'
      . '<div class="ax-section-eyebrow">DIVISION PORTALS &amp; APPROVAL QUEUE</div>'
      . '<div class="ax-card" style="padding:0;overflow:hidden;">'
      . '<div style="padding:16px 20px;border-bottom:1px solid #e7e7ed;display:flex;justify-content:space-between;align-items:center;">'
      . '<div><div class="ax-card-kicker">OPERATING DIVISION PORTALS</div><div class="ax-card-desc">Inspect division architecture, operational metrics, and content owners</div></div>'
      . '<a class="ax-btn ax-btn-outline ax-btn-sm" href="/units">Card View</a>'
      . '</div>'
      . '<table class="ax-list-table"><tbody>' . $unitRows . '</tbody></table>'
      . '</div>';

    return [
      '#markup' => Markup::create($html),
      '#cache' => ['contexts' => ['url.query_args'], 'tags' => ['node_list']],
    ];
  }

  public function analytics(): array {
    $html = '<div class="ax-page-head">'
      . '<h1 class="ax-page-title">Analytics &amp; Platform Insights</h1>'
      . '<a class="ax-btn ax-btn-outline ax-btn-sm" href="/">Back to Dashboard</a>'
      . '</div>'
      . '<div class="ax-card" style="margin-bottom:16px;">'
      . '<div class="ax-card-head"><div><div class="ax-card-kicker">GLOBAL PORTAL VISITOR BEHAVIOR</div><div class="ax-card-desc">Aggregated employee, dealer, and customer portal telemetry</div></div><span class="ax-badge ax-badge-slate">Last 30 Days</span></div>'
      . '<div class="ax-mini-kpis" style="grid-template-columns:repeat(6,minmax(0,1fr));">'
      . '<div class="ax-mini-kpi"><span>Unique Visitors</span><strong>184.2K</strong><em>+24.8%</em></div>'
      . '<div class="ax-mini-kpi"><span>Page Views</span><strong>612.9K</strong><em>+31.2%</em></div>'
      . '<div class="ax-mini-kpi"><span>Bounce Rate</span><strong>19.4%</strong><em>-6.2%</em></div>'
      . '<div class="ax-mini-kpi"><span>Avg Session</span><strong>06m 42s</strong><em>+14.1%</em></div>'
      . '<div class="ax-mini-kpi"><span>API Requests</span><strong>4.8M</strong><em>99.98% 2xx</em></div>'
      . '<div class="ax-mini-kpi"><span>Search Hit Rate</span><strong>94.6%</strong><em>&lt;120ms</em></div>'
      . '</div>'
      . '<svg viewBox="0 0 820 190" width="100%" height="190">'
      . '<line x1="40" y1="25" x2="800" y2="25" stroke="#e7e7ed" stroke-dasharray="3 3"/>'
      . '<line x1="40" y1="70" x2="800" y2="70" stroke="#e7e7ed" stroke-dasharray="3 3"/>'
      . '<line x1="40" y1="115" x2="800" y2="115" stroke="#e7e7ed" stroke-dasharray="3 3"/>'
      . '<line x1="40" y1="160" x2="800" y2="160" stroke="#cdcdd8"/>'
      . '<polyline fill="none" stroke="#0b5fff" stroke-width="2.5" points="50,125 140,95 230,108 320,76 410,82 500,52 590,64 680,38 785,26"/>'
      . '<text x="50" y="178" font-size="11" fill="#6b6c7e" text-anchor="middle">Week 1</text>'
      . '<text x="230" y="178" font-size="11" fill="#6b6c7e" text-anchor="middle">Week 2</text>'
      . '<text x="410" y="178" font-size="11" fill="#6b6c7e" text-anchor="middle">Week 3</text>'
      . '<text x="590" y="178" font-size="11" fill="#6b6c7e" text-anchor="middle">Week 4</text>'
      . '<text x="785" y="178" font-size="11" fill="#6b6c7e" text-anchor="middle">Current</text>'
      . '</svg>'
      . '</div>'
      . '<div class="ax-two-metrics">'
      . '<div class="ax-card">'
      . '<div class="ax-card-head"><div><div class="ax-card-kicker">REGIONAL USER DISTRIBUTION</div></div><span class="ax-badge ax-badge-blue">Global</span></div>'
      . '<table class="ax-dist-table"><tbody>'
      . '<tr><td class="ax-dist-label">North America</td><td><div class="ax-dist-track"><div class="ax-dist-fill" style="width:48%;">3.5M users</div></div></td><td class="ax-dist-pct">48%</td></tr>'
      . '<tr><td class="ax-dist-label">EMEA</td><td><div class="ax-dist-track"><div class="ax-dist-fill" style="width:34%;">2.4M users</div></div></td><td class="ax-dist-pct">34%</td></tr>'
      . '<tr><td class="ax-dist-label">APAC</td><td><div class="ax-dist-track"><div class="ax-dist-fill" style="width:18%;">1.1M users</div></div></td><td class="ax-dist-pct">18%</td></tr>'
      . '</tbody></table>'
      . '</div>'
      . '<div class="ax-card">'
      . '<div class="ax-card-head"><div><div class="ax-card-kicker">CHANNEL &amp; DEVICE DELIVERY</div></div><span class="ax-badge ax-badge-green">WCAG 2.1 AA</span></div>'
      . '<table class="ax-dist-table"><tbody>'
      . '<tr><td class="ax-dist-label">Desktop Portal</td><td><div class="ax-dist-track"><div class="ax-dist-fill" style="width:68%;">68%</div></div></td><td class="ax-dist-pct">68%</td></tr>'
      . '<tr><td class="ax-dist-label">Mobile Responsive</td><td><div class="ax-dist-track"><div class="ax-dist-fill" style="width:22%;">22%</div></div></td><td class="ax-dist-pct">22%</td></tr>'
      . '<tr><td class="ax-dist-label">Headless API Clients</td><td><div class="ax-dist-track"><div class="ax-dist-fill" style="width:10%;">10%</div></div></td><td class="ax-dist-pct">10%</td></tr>'
      . '</tbody></table>'
      . '</div>'
      . '</div>';

    return [
      '#markup' => Markup::create($html),
    ];
  }

  public function units(Request $request): array {
    $sectorFilter = trim((string) $request->query->get('sector', ''));
    $qFilter = strtolower(trim((string) $request->query->get('q', '')));

    $allUnits = $this->loadNodes('business_unit', FALSE);
    $sectors = [];
    foreach ($allUnits as $unit) {
      $sec = $this->termName($unit, 'field_sector');
      if ($sec !== '') {
        $sectors[$sec] = $sec;
      }
    }
    ksort($sectors);

    $filtered = [];
    foreach ($allUnits as $unit) {
      $sec = $this->termName($unit, 'field_sector');
      if ($sectorFilter !== '' && $sec !== $sectorFilter) {
        continue;
      }
      if ($qFilter !== '') {
        $haystack = strtolower($unit->label() . ' ' . $sec . ' ' . $this->fieldVal($unit, 'field_portal_type') . ' ' . strip_tags($this->fieldVal($unit, 'body')));
        if (!str_contains($haystack, $qFilter)) {
          continue;
        }
      }
      $filtered[] = $unit;
    }

    $optionsHtml = '<option value="">All Business Sectors</option>';
    foreach ($sectors as $sec) {
      $sel = ($sec === $sectorFilter) ? ' selected' : '';
      $optionsHtml .= '<option value="' . Html::escape($sec) . '"' . $sel . '>' . Html::escape($sec) . '</option>';
    }

    $cardsHtml = '';
    foreach ($filtered as $unit) {
      $title = Html::escape($unit->label());
      $url = Html::escape($unit->toUrl()->toString());
      $sector = Html::escape($this->termName($unit, 'field_sector'));
      $portalType = Html::escape($this->fieldVal($unit, 'field_portal_type'));
      $sla = Html::escape($this->fieldVal($unit, 'field_uptime_sla', '99.98%'));
      $m1v = Html::escape($this->fieldVal($unit, 'field_metric_one_value'));
      $m1l = Html::escape($this->fieldVal($unit, 'field_metric_one_label'));
      $m2v = Html::escape($this->fieldVal($unit, 'field_metric_two_value'));
      $m2l = Html::escape($this->fieldVal($unit, 'field_metric_two_label'));
      $summary = Html::escape(strip_tags($this->fieldVal($unit, 'body')));
      $state = $unit->isPublished()
        ? '<span class="ax-badge ax-badge-green">Active</span>'
        : '<span class="ax-badge ax-badge-amber">In Review</span>';

      $cardsHtml .= '<article class="ax-ref-card">'
        . '<div>'
        . '<div style="display:flex;justify-content:space-between;align-items:center;gap:8px;">'
        . '<span class="ax-badge ax-badge-blue">' . $sector . '</span>' . $state
        . '</div>'
        . '<h3>' . $title . '</h3>'
        . '<div class="ax-ref-meta">' . $portalType . '</div>'
        . '<p style="font-size:12.5px;color:#6b6c7e;margin:0;">' . $summary . '</p>'
        . '<div class="ax-ref-metrics">'
        . '<div><strong>' . $m1v . '</strong><span>' . $m1l . '</span></div>'
        . '<div><strong>' . $m2v . '</strong><span>' . $m2l . '</span></div>'
        . '</div>'
        . '</div>'
        . '<div style="display:flex;justify-content:space-between;align-items:center;padding-top:10px;border-top:1px solid #e7e7ed;">'
        . '<span style="font-size:12px;color:#6b6c7e;">Uptime: <strong>' . $sla . '</strong></span>'
        . '<a class="ax-btn ax-btn-primary ax-btn-sm" href="' . $url . '">Open Portal</a>'
        . '</div>'
        . '</article>';
    }

    $html = '<div class="ax-page-head"><h1 class="ax-page-title">Division Portals</h1></div>'
      . '<form method="get" class="ax-filter-bar">'
      . '<input type="search" name="q" value="' . Html::escape((string) $request->query->get('q', '')) . '" placeholder="Search business units, portals..." />'
      . '<select name="sector">' . $optionsHtml . '</select>'
      . '<button class="ax-btn ax-btn-primary ax-btn-sm" type="submit">Apply Filter</button>'
      . '<a class="ax-btn ax-btn-outline ax-btn-sm" href="/units">Reset</a>'
      . '<span style="margin-left:auto;font-size:12px;color:#6b6c7e;">Showing <strong>' . count($filtered) . '</strong> division portals</span>'
      . '</form>'
      . '<div class="ax-cards-grid">' . $cardsHtml . '</div>';

    return [
      '#markup' => Markup::create($html),
      '#cache' => ['contexts' => ['url.query_args'], 'tags' => ['node_list']],
    ];
  }

  public function governance(Request $request): array {
    $domFilter = trim((string) $request->query->get('domain', ''));
    $controls = $this->loadNodes('governance_control', TRUE);

    $domains = [];
    foreach ($controls as $c) {
      $dom = $this->termName($c, 'field_control_domain');
      if ($dom !== '') {
        $domains[$dom] = $dom;
      }
    }
    ksort($domains);

    $rowsHtml = '';
    $count = 0;
    foreach ($controls as $c) {
      $dom = $this->termName($c, 'field_control_domain');
      if ($domFilter !== '' && $dom !== $domFilter) {
        continue;
      }
      $count++;
      $code = Html::escape($this->fieldVal($c, 'field_control_code'));
      $tier = Html::escape($this->fieldVal($c, 'field_tier'));
      $mode = Html::escape($this->fieldVal($c, 'field_implementation_mode'));
      $approach = Html::escape($this->fieldVal($c, 'field_approach'));
      $score = Html::escape($this->fieldVal($c, 'field_score', '95'));
      $title = Html::escape($c->label());
      $ctrlUrl = Html::escape($c->toUrl()->toString());
      $desc = Html::escape(strip_tags($this->fieldVal($c, 'body')));

      $unitHtml = 'Global Standard';
      if ($c->hasField('field_division_unit') && !$c->get('field_division_unit')->isEmpty()) {
        $unitNode = $c->get('field_division_unit')->entity;
        if ($unitNode) {
          $unitHtml = '<a href="' . Html::escape($unitNode->toUrl()->toString()) . '" style="font-weight:600;text-decoration:none;">' . Html::escape($unitNode->label()) . '</a>';
        }
      }

      $badgeClass = $mode === 'Native Platform' ? 'ax-badge-green' : 'ax-badge-blue';
      $rowsHtml .= '<tr>'
        . '<td><strong>' . $code . '</strong></td>'
        . '<td><strong>' . Html::escape($dom) . '</strong><br><span style="font-size:11px;color:#6b6c7e;">' . $tier . '</span></td>'
        . '<td><a href="' . $ctrlUrl . '" style="font-weight:700;text-decoration:none;">' . $title . '</a><br><span style="font-size:12px;color:#6b6c7e;">' . $desc . '</span><br><span style="font-size:12px;"><strong>Implementation:</strong> ' . $approach . '</span></td>'
        . '<td><span class="ax-badge ' . $badgeClass . '">' . $mode . '</span></td>'
        . '<td>' . $unitHtml . '</td>'
        . '<td><strong>' . $score . '%</strong></td>'
        . '</tr>';
    }

    $optionsHtml = '<option value="">All Domains</option>';
    foreach ($domains as $dom) {
      $sel = ($dom === $domFilter) ? ' selected' : '';
      $optionsHtml .= '<option value="' . Html::escape($dom) . '"' . $sel . '>' . Html::escape($dom) . '</option>';
    }

    $html = '<div class="ax-page-head"><h1 class="ax-page-title">Governance &amp; Controls</h1></div>'
      . '<form method="get" class="ax-filter-bar">'
      . '<select name="domain">' . $optionsHtml . '</select>'
      . '<button class="ax-btn ax-btn-primary ax-btn-sm" type="submit">Filter</button>'
      . '<a class="ax-btn ax-btn-outline ax-btn-sm" href="/governance">Reset</a>'
      . '<a class="ax-btn ax-btn-outline ax-btn-sm" style="margin-left:auto;" href="/governance/export">Export CSV</a>'
      . '</form>'
      . '<div class="ax-table-wrap"><table class="ax-table">'
      . '<thead><tr><th>Control ID</th><th>Domain</th><th>Control &amp; Architecture</th><th>Execution</th><th>Primary Division</th><th>Adoption</th></tr></thead>'
      . '<tbody>' . $rowsHtml . '</tbody>'
      . '</table></div>'
      . '<p style="font-size:12px;color:#6b6c7e;margin-top:10px;">Showing ' . $count . ' active governance controls.</p>';

    return [
      '#markup' => Markup::create($html),
      '#cache' => ['contexts' => ['url.query_args'], 'tags' => ['node_list']],
    ];
  }

  public function exportGovernance(): Response {
    $controls = $this->loadNodes('governance_control', TRUE);
    $handle = fopen('php://temp', 'r+');
    fputcsv($handle, ['Control ID', 'Domain', 'Tier', 'Control', 'Execution Mode', 'Adoption', 'Implementation', 'Primary Division']);
    foreach ($controls as $c) {
      $division = 'Global';
      if ($c->hasField('field_division_unit') && !$c->get('field_division_unit')->isEmpty()) {
        $unitNode = $c->get('field_division_unit')->entity;
        if ($unitNode) {
          $division = $unitNode->label();
        }
      }
      fputcsv($handle, [
        $this->fieldVal($c, 'field_control_code'),
        $this->termName($c, 'field_control_domain'),
        $this->fieldVal($c, 'field_tier'),
        $c->label(),
        $this->fieldVal($c, 'field_implementation_mode'),
        $this->fieldVal($c, 'field_score', '95') . '%',
        $this->fieldVal($c, 'field_approach'),
        $division,
      ]);
    }
    rewind($handle);
    $csv = (string) stream_get_contents($handle);
    fclose($handle);

    return new Response($csv, 200, [
      'Content-Type' => 'text/csv; charset=UTF-8',
      'Content-Disposition' => 'attachment; filename="enterprise_governance_controls.csv"',
    ]);
  }

  public function briefs(): array {
    $briefs = $this->loadNodes('executive_brief', TRUE);
    $cards = '';
    foreach ($briefs as $b) {
      $title = Html::escape($b->label());
      $url = Html::escape($b->toUrl()->toString());
      $docCode = Html::escape($this->fieldVal($b, 'field_doc_code'));
      $version = Html::escape($this->fieldVal($b, 'field_version', 'v1.0'));
      $summary = Html::escape(strip_tags($this->fieldVal($b, 'body')));
      $cards .= '<article class="ax-ref-card">'
        . '<div>'
        . '<div style="display:flex;justify-content:space-between;align-items:center;">'
        . '<span class="ax-badge ax-badge-blue">' . $docCode . '</span>'
        . '<span class="ax-badge ax-badge-green">' . $version . '</span>'
        . '</div>'
        . '<h3>' . $title . '</h3>'
        . '<p style="font-size:12.5px;color:#6b6c7e;">' . $summary . '</p>'
        . '</div>'
        . '<div style="padding-top:10px;border-top:1px solid #e7e7ed;">'
        . '<a class="ax-btn ax-btn-primary ax-btn-sm" href="' . $url . '">Read Policy Brief</a>'
        . '</div>'
        . '</article>';
    }

    return [
      '#markup' => Markup::create('<div class="ax-page-head"><h1 class="ax-page-title">Policy &amp; Architecture Vault</h1></div><div class="ax-cards-grid">' . $cards . '</div>'),
      '#cache' => ['tags' => ['node_list']],
    ];
  }

}
