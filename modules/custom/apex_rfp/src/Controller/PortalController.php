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

  private function termNames(Node $node, string $field): array {
    if (!$node->hasField($field) || $node->get($field)->isEmpty()) {
      return [];
    }
    $names = [];
    foreach ($node->get($field)->referencedEntities() as $term) {
      $names[] = (string) $term->label();
    }
    return $names;
  }

  private function fieldVal(Node $node, string $field, string $default = ''): string {
    if (!$node->hasField($field) || $node->get($field)->isEmpty()) {
      return $default;
    }
    return (string) $node->get($field)->value;
  }

  public function overview(Request $request): array {
    $allRefs = $this->loadNodes('client_reference', FALSE);
    $publishedRefs = array_filter($allRefs, fn(Node $n) => $n->isPublished());
    $reqs = $this->loadNodes('rfp_requirement', TRUE);
    $briefs = $this->loadNodes('executive_brief', TRUE);

    $industryFilter = trim((string) $request->query->get('industry', ''));
    $industries = [];
    foreach ($allRefs as $ref) {
      $ind = $this->termName($ref, 'field_industry');
      if ($ind !== '') {
        $industries[$ind] = $ind;
      }
    }
    ksort($industries);

    $filteredRefs = array_filter($allRefs, function (Node $ref) use ($industryFilter) {
      if ($industryFilter === '') {
        return TRUE;
      }
      return $this->termName($ref, 'field_industry') === $industryFilter;
    });

    $totalScore = 0;
    $oobCount = 0;
    $catTotals = [];
    foreach ($reqs as $r) {
      $score = (int) $this->fieldVal($r, 'field_score', '100');
      $totalScore += $score;
      if ($this->fieldVal($r, 'field_compliance_level') === 'Out-of-the-Box') {
        $oobCount++;
      }
      $cat = $this->termName($r, 'field_rfp_category') ?: 'Core Platform';
      $catTotals[$cat][] = $score;
    }
    $avgCompliance = count($reqs) ? round($totalScore / count($reqs), 1) : 100;
    $oobPct = count($reqs) ? (int) round(($oobCount / count($reqs)) * 100) : 100;
    $extPct = max(0, 100 - $oobPct);
    $pubPct = count($allRefs) ? (int) round((count($publishedRefs) / count($allRefs)) * 100) : 100;
    $revPct = max(0, 100 - $pubPct);

    $barRows = '';
    foreach ($catTotals as $cat => $scores) {
      $avg = round(array_sum($scores) / count($scores), 1);
      $barRows .= '<tr>'
        . '<td class="ax-dist-label">' . Html::escape($cat) . '</td>'
        . '<td><div class="ax-dist-track"><div class="ax-dist-fill" style="width:' . $avg . '%">' . count($scores) . ' req</div></div></td>'
        . '<td class="ax-dist-pct">' . $avg . '%</td>'
        . '</tr>';
    }

    $refRows = '';
    foreach ($filteredRefs as $ref) {
      $title = Html::escape($ref->label());
      $url = Html::escape($ref->toUrl()->toString());
      $ind = Html::escape($this->termName($ref, 'field_industry'));
      $portal = Html::escape($this->fieldVal($ref, 'field_portal_type'));
      $m1v = Html::escape($this->fieldVal($ref, 'field_metric_one_value'));
      $m1l = Html::escape($this->fieldVal($ref, 'field_metric_one_label'));
      $sla = Html::escape($this->fieldVal($ref, 'field_uptime_sla'));
      $statusBadge = $ref->isPublished()
        ? '<span class="ax-badge ax-badge-green">Verified</span>'
        : '<span class="ax-badge ax-badge-amber">In Review</span>';

      $refRows .= '<tr>'
        . '<td><a class="ax-asset-title" href="' . $url . '">' . $title . '</a><span class="ax-asset-sub">' . $portal . '</span></td>'
        . '<td><span class="ax-badge ax-badge-blue">' . $ind . '</span></td>'
        . '<td><strong>' . $m1v . '</strong> <span class="ax-asset-sub">' . $m1l . '</span></td>'
        . '<td><strong>' . $sla . '</strong></td>'
        . '<td>' . $statusBadge . '</td>'
        . '<td style="text-align:right;"><a class="ax-btn ax-btn-outline ax-btn-sm" href="' . $url . '">Inspect</a></td>'
        . '</tr>';
    }

    $indOptions = '<option value="">All Industries</option>';
    foreach ($industries as $ind) {
      $sel = ($ind === $industryFilter) ? ' selected' : '';
      $indOptions .= '<option value="' . Html::escape($ind) . '"' . $sel . '>' . Html::escape($ind) . '</option>';
    }

    $html = '<div class="ax-page-head">'
      . '<h1 class="ax-page-title">Dashboard</h1>'
      . '<div style="display:flex;gap:8px;">'
      . '<a class="ax-btn ax-btn-outline ax-btn-sm" href="/analytics">Full Analytics</a>'
      . '<a class="ax-btn ax-btn-primary ax-btn-sm" href="/rfp-matrix/export">Export Compliance CSV</a>'
      . '</div>'
      . '</div>'
      . '<form method="get" class="ax-toolbar-pills">'
      . '<select class="ax-pill-select" name="industry" onchange="this.form.submit()">' . $indOptions . '</select>'
      . '<span class="ax-pill-select" style="cursor:default;">RFP-2026-ENT-048</span>'
      . '<span class="ax-pill-select" style="cursor:default;">All Languages (19)</span>'
      . '</form>'
      . '<div class="ax-section-eyebrow">WHAT\'S NEW &amp; PORTFOLIO SNAPSHOT</div>'
      . '<div class="ax-two-metrics">'
      . '<div class="ax-card">'
      . '<div class="ax-card-head"><div><div class="ax-card-kicker">CLIENT REFERENCES</div><div class="ax-card-desc">Audited enterprise deployments ready for RFP validation</div></div><span class="ax-badge ax-badge-slate">Live Portfolio</span></div>'
      . '<div class="ax-big-stat">' . count($allRefs) . ' enterprise case studies</div>'
      . '<div class="ax-delta-up">' . count($publishedRefs) . ' verified &amp; published · ' . (count($allRefs) - count($publishedRefs)) . ' in editorial review</div>'
      . '<div class="ax-card-substats"><span><strong>6</strong> Industries</span><span><strong>10</strong> Core Capabilities</span><span><strong>99.98%</strong> Avg SLA</span></div>'
      . '</div>'
      . '<div class="ax-card">'
      . '<div class="ax-card-head"><div><div class="ax-card-kicker">RFP COMPLIANCE &amp; BRIEFINGS</div><div class="ax-card-desc">Mapped technical, security, and governance coverage</div></div><span class="ax-badge ax-badge-green">' . $avgCompliance . '% Ready</span></div>'
      . '<div class="ax-big-stat">' . count($reqs) . ' mapped requirements</div>'
      . '<div class="ax-delta-up">' . $oobPct . '% fulfilled out-of-the-box without custom core hacks</div>'
      . '<div class="ax-card-substats"><span><strong>' . count($briefs) . '</strong> Solution Briefs</span><span><strong>3</strong> RBAC Roles</span><span><strong>100%</strong> Security Fit</span></div>'
      . '</div>'
      . '</div>'
      . '<div class="ax-section-eyebrow">CAPABILITY DISTRIBUTION</div>'
      . '<div class="ax-card">'
      . '<div class="ax-card-head"><div><div class="ax-card-kicker">INVENTORY &amp; READINESS ANALYSIS</div><div class="ax-card-desc">Compliance score breakdown across all evaluated RFP capability domains</div></div><a class="ax-btn ax-btn-outline ax-btn-sm" href="/rfp-matrix">View Matrix</a></div>'
      . '<table class="ax-dist-table">'
      . '<thead><tr><th>Domain Category</th><th>Readiness Coverage</th><th style="text-align:right;">Score</th></tr></thead>'
      . '<tbody>' . $barRows . '</tbody>'
      . '</table>'
      . '</div>'
      . '<div class="ax-section-eyebrow">TELEMETRY &amp; AUDIENCE FIT</div>'
      . '<div class="ax-analytics-grid">'
      . '<div class="ax-card">'
      . '<div class="ax-card-head"><div><div class="ax-card-kicker">PLATFORM ADOPTION &amp; TRAFFIC</div><div class="ax-card-desc">Aggregated monthly engagement across deployed client portals</div></div><span class="ax-badge ax-badge-slate">Last 6 Months</span></div>'
      . '<div class="ax-mini-kpis">'
      . '<div class="ax-mini-kpi"><span>Active Users</span><strong>5.5M</strong><em>+18.4%</em></div>'
      . '<div class="ax-mini-kpi"><span>Uptime SLA</span><strong>99.98%</strong><em>Measured</em></div>'
      . '<div class="ax-mini-kpi"><span>Avg Go-Live</span><strong>6.8 mo</strong><em>On Schedule</em></div>'
      . '<div class="ax-mini-kpi"><span>Adoption</span><strong>91.2%</strong><em>+12.0%</em></div>'
      . '</div>'
      . '<svg viewBox="0 0 540 150" width="100%" height="150" aria-label="Adoption Trend Chart">'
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
      . '<div class="ax-card-head"><div><div class="ax-card-kicker">FIT &amp; GOVERNANCE SPLIT</div><div class="ax-card-desc">Core platform fit vs editorial approval state</div></div><span class="ax-badge ax-badge-blue">Live SQLite</span></div>'
      . '<div class="ax-donuts-wrap">'
      . '<div class="ax-donut-box">'
      . '<div class="ax-donut-title">RFP Core Fit</div>'
      . '<svg viewBox="0 0 36 36" width="112" height="112">'
      . '<circle cx="18" cy="18" r="15.915" fill="none" stroke="#ffb469" stroke-width="5"></circle>'
      . '<circle cx="18" cy="18" r="15.915" fill="none" stroke="#0b5fff" stroke-width="5" stroke-dasharray="' . $oobPct . ' ' . $extPct . '" stroke-dashoffset="25"></circle>'
      . '<text x="18" y="19.5" text-anchor="middle" font-size="5.5" font-weight="700" fill="#272833">' . $oobPct . '%</text>'
      . '</svg>'
      . '<div class="ax-donut-legend">'
      . '<div class="ax-legend-row"><span class="ax-swatch" style="background:#0b5fff;"></span><span>Out-of-the-Box (' . $oobPct . '%)</span></div>'
      . '<div class="ax-legend-row"><span class="ax-swatch" style="background:#ffb469;"></span><span>Extensions (' . $extPct . '%)</span></div>'
      . '</div>'
      . '</div>'
      . '<div class="ax-donut-box">'
      . '<div class="ax-donut-title">Reference Sign-Off</div>'
      . '<svg viewBox="0 0 36 36" width="112" height="112">'
      . '<circle cx="18" cy="18" r="15.915" fill="none" stroke="#f59e0b" stroke-width="5"></circle>'
      . '<circle cx="18" cy="18" r="15.915" fill="none" stroke="#287d3c" stroke-width="5" stroke-dasharray="' . $pubPct . ' ' . $revPct . '" stroke-dashoffset="25"></circle>'
      . '<text x="18" y="19.5" text-anchor="middle" font-size="5.5" font-weight="700" fill="#272833">' . count($publishedRefs) . '/' . count($allRefs) . '</text>'
      . '</svg>'
      . '<div class="ax-donut-legend">'
      . '<div class="ax-legend-row"><span class="ax-swatch" style="background:#287d3c;"></span><span>Verified (' . count($publishedRefs) . ')</span></div>'
      . '<div class="ax-legend-row"><span class="ax-swatch" style="background:#f59e0b;"></span><span>In Review (' . (count($allRefs) - count($publishedRefs)) . ')</span></div>'
      . '</div>'
      . '</div>'
      . '</div>'
      . '</div>'
      . '</div>'
      . '<div class="ax-section-eyebrow">CLIENT REFERENCES &amp; GOVERNANCE QUEUE</div>'
      . '<div class="ax-card" style="padding:0;overflow:hidden;">'
      . '<div style="padding:16px 20px;border-bottom:1px solid #e7e7ed;display:flex;justify-content:space-between;align-items:center;">'
      . '<div><div class="ax-card-kicker">VERIFIED &amp; IN-REVIEW REFERENCE DIRECTORY</div><div class="ax-card-desc">Click any client to inspect full architecture, challenge, and executive sponsor</div></div>'
      . '<a class="ax-btn ax-btn-outline ax-btn-sm" href="/references">Card View</a>'
      . '</div>'
      . '<table class="ax-list-table"><tbody>' . $refRows . '</tbody></table>'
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
      . '<div class="ax-card-head"><div><div class="ax-card-kicker">PORTAL VISITOR BEHAVIOR</div><div class="ax-card-desc">Aggregated executive &amp; enterprise portal benchmark telemetry</div></div><span class="ax-badge ax-badge-slate">Last 30 Days</span></div>'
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
      . '<div class="ax-card-head"><div><div class="ax-card-kicker">DEPLOYMENT DISTRIBUTION BY REGION</div></div><span class="ax-badge ax-badge-blue">Global</span></div>'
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

  public function references(Request $request): array {
    $industryFilter = trim((string) $request->query->get('industry', ''));
    $qFilter = strtolower(trim((string) $request->query->get('q', '')));

    $allRefs = $this->loadNodes('client_reference', FALSE);
    $industries = [];
    foreach ($allRefs as $ref) {
      $ind = $this->termName($ref, 'field_industry');
      if ($ind !== '') {
        $industries[$ind] = $ind;
      }
    }
    ksort($industries);

    $filtered = [];
    foreach ($allRefs as $ref) {
      $ind = $this->termName($ref, 'field_industry');
      if ($industryFilter !== '' && $ind !== $industryFilter) {
        continue;
      }
      if ($qFilter !== '') {
        $haystack = strtolower($ref->label() . ' ' . $ind . ' ' . $this->fieldVal($ref, 'field_portal_type') . ' ' . strip_tags($this->fieldVal($ref, 'body')));
        if (!str_contains($haystack, $qFilter)) {
          continue;
        }
      }
      $filtered[] = $ref;
    }

    $optionsHtml = '<option value="">All Industries</option>';
    foreach ($industries as $ind) {
      $sel = ($ind === $industryFilter) ? ' selected' : '';
      $optionsHtml .= '<option value="' . Html::escape($ind) . '"' . $sel . '>' . Html::escape($ind) . '</option>';
    }

    $cardsHtml = '';
    foreach ($filtered as $ref) {
      $title = Html::escape($ref->label());
      $url = Html::escape($ref->toUrl()->toString());
      $industry = Html::escape($this->termName($ref, 'field_industry'));
      $portalType = Html::escape($this->fieldVal($ref, 'field_portal_type'));
      $sla = Html::escape($this->fieldVal($ref, 'field_uptime_sla', '99.98%'));
      $m1v = Html::escape($this->fieldVal($ref, 'field_metric_one_value'));
      $m1l = Html::escape($this->fieldVal($ref, 'field_metric_one_label'));
      $m2v = Html::escape($this->fieldVal($ref, 'field_metric_two_value'));
      $m2l = Html::escape($this->fieldVal($ref, 'field_metric_two_label'));
      $summary = Html::escape(strip_tags($this->fieldVal($ref, 'body')));
      $state = $ref->isPublished()
        ? '<span class="ax-badge ax-badge-green">Verified</span>'
        : '<span class="ax-badge ax-badge-amber">In Review</span>';

      $cardsHtml .= '<article class="ax-ref-card">'
        . '<div>'
        . '<div style="display:flex;justify-content:space-between;align-items:center;gap:8px;">'
        . '<span class="ax-badge ax-badge-blue">' . $industry . '</span>' . $state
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
        . '<span style="font-size:12px;color:#6b6c7e;">SLA: <strong>' . $sla . '</strong></span>'
        . '<a class="ax-btn ax-btn-primary ax-btn-sm" href="' . $url . '">Inspect Case Study</a>'
        . '</div>'
        . '</article>';
    }

    $html = '<div class="ax-page-head"><h1 class="ax-page-title">Client References</h1></div>'
      . '<form method="get" class="ax-filter-bar">'
      . '<input type="search" name="q" value="' . Html::escape((string) $request->query->get('q', '')) . '" placeholder="Search clients, scope, platforms..." />'
      . '<select name="industry">' . $optionsHtml . '</select>'
      . '<button class="ax-btn ax-btn-primary ax-btn-sm" type="submit">Apply Filter</button>'
      . '<a class="ax-btn ax-btn-outline ax-btn-sm" href="/references">Reset</a>'
      . '<span style="margin-left:auto;font-size:12px;color:#6b6c7e;">Showing <strong>' . count($filtered) . '</strong> references</span>'
      . '</form>'
      . '<div class="ax-cards-grid">' . $cardsHtml . '</div>';

    return [
      '#markup' => Markup::create($html),
      '#cache' => ['contexts' => ['url.query_args'], 'tags' => ['node_list']],
    ];
  }

  public function matrix(Request $request): array {
    $catFilter = trim((string) $request->query->get('category', ''));
    $reqs = $this->loadNodes('rfp_requirement', TRUE);

    $categories = [];
    foreach ($reqs as $r) {
      $cat = $this->termName($r, 'field_rfp_category');
      if ($cat !== '') {
        $categories[$cat] = $cat;
      }
    }
    ksort($categories);

    $rowsHtml = '';
    $count = 0;
    foreach ($reqs as $r) {
      $cat = $this->termName($r, 'field_rfp_category');
      if ($catFilter !== '' && $cat !== $catFilter) {
        continue;
      }
      $count++;
      $code = Html::escape($this->fieldVal($r, 'field_req_code'));
      $priority = Html::escape($this->fieldVal($r, 'field_priority'));
      $compliance = Html::escape($this->fieldVal($r, 'field_compliance_level'));
      $approach = Html::escape($this->fieldVal($r, 'field_approach'));
      $score = Html::escape($this->fieldVal($r, 'field_score', '100'));
      $title = Html::escape($r->label());
      $reqUrl = Html::escape($r->toUrl()->toString());
      $desc = Html::escape(strip_tags($this->fieldVal($r, 'body')));

      $refHtml = 'Internal Standard';
      if ($r->hasField('field_evidence_ref') && !$r->get('field_evidence_ref')->isEmpty()) {
        $refNode = $r->get('field_evidence_ref')->entity;
        if ($refNode) {
          $refHtml = '<a href="' . Html::escape($refNode->toUrl()->toString()) . '" style="font-weight:600;text-decoration:none;">' . Html::escape($refNode->label()) . '</a>';
        }
      }

      $badgeClass = $compliance === 'Out-of-the-Box' ? 'ax-badge-green' : 'ax-badge-blue';
      $rowsHtml .= '<tr>'
        . '<td><strong>' . $code . '</strong></td>'
        . '<td><strong>' . Html::escape($cat) . '</strong><br><span style="font-size:11px;color:#6b6c7e;">' . $priority . '</span></td>'
        . '<td><a href="' . $reqUrl . '" style="font-weight:700;text-decoration:none;">' . $title . '</a><br><span style="font-size:12px;color:#6b6c7e;">' . $desc . '</span><br><span style="font-size:12px;"><strong>Approach:</strong> ' . $approach . '</span></td>'
        . '<td><span class="ax-badge ' . $badgeClass . '">' . $compliance . '</span></td>'
        . '<td>' . $refHtml . '</td>'
        . '<td><strong>' . $score . '%</strong></td>'
        . '</tr>';
    }

    $optionsHtml = '<option value="">All Categories</option>';
    foreach ($categories as $cat) {
      $sel = ($cat === $catFilter) ? ' selected' : '';
      $optionsHtml .= '<option value="' . Html::escape($cat) . '"' . $sel . '>' . Html::escape($cat) . '</option>';
    }

    $html = '<div class="ax-page-head"><h1 class="ax-page-title">RFP Compliance Matrix</h1></div>'
      . '<form method="get" class="ax-filter-bar">'
      . '<select name="category">' . $optionsHtml . '</select>'
      . '<button class="ax-btn ax-btn-primary ax-btn-sm" type="submit">Filter</button>'
      . '<a class="ax-btn ax-btn-outline ax-btn-sm" href="/rfp-matrix">Reset</a>'
      . '<a class="ax-btn ax-btn-outline ax-btn-sm" style="margin-left:auto;" href="/rfp-matrix/export">Export CSV</a>'
      . '</form>'
      . '<div class="ax-table-wrap"><table class="ax-table">'
      . '<thead><tr><th>Code</th><th>Category</th><th>Requirement &amp; Architecture</th><th>Compliance</th><th>Evidence Reference</th><th>Score</th></tr></thead>'
      . '<tbody>' . $rowsHtml . '</tbody>'
      . '</table></div>'
      . '<p style="font-size:12px;color:#6b6c7e;margin-top:10px;">Showing ' . $count . ' mapped requirements.</p>';

    return [
      '#markup' => Markup::create($html),
      '#cache' => ['contexts' => ['url.query_args'], 'tags' => ['node_list']],
    ];
  }

  public function exportMatrix(): Response {
    $reqs = $this->loadNodes('rfp_requirement', TRUE);
    $handle = fopen('php://temp', 'r+');
    fputcsv($handle, ['Code', 'Category', 'Priority', 'Requirement', 'Compliance', 'Score', 'Approach', 'Evidence Client']);
    foreach ($reqs as $r) {
      $evidence = 'N/A';
      if ($r->hasField('field_evidence_ref') && !$r->get('field_evidence_ref')->isEmpty()) {
        $refNode = $r->get('field_evidence_ref')->entity;
        if ($refNode) {
          $evidence = $refNode->label();
        }
      }
      fputcsv($handle, [
        $this->fieldVal($r, 'field_req_code'),
        $this->termName($r, 'field_rfp_category'),
        $this->fieldVal($r, 'field_priority'),
        $r->label(),
        $this->fieldVal($r, 'field_compliance_level'),
        $this->fieldVal($r, 'field_score', '100') . '%',
        $this->fieldVal($r, 'field_approach'),
        $evidence,
      ]);
    }
    rewind($handle);
    $csv = (string) stream_get_contents($handle);
    fclose($handle);

    return new Response($csv, 200, [
      'Content-Type' => 'text/csv; charset=UTF-8',
      'Content-Disposition' => 'attachment; filename="rfp_compliance_matrix.csv"',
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
        . '<a class="ax-btn ax-btn-primary ax-btn-sm" href="' . $url . '">Read Brief</a>'
        . '</div>'
        . '</article>';
    }

    return [
      '#markup' => Markup::create('<div class="ax-page-head"><h1 class="ax-page-title">Solution Briefs</h1></div><div class="ax-cards-grid">' . $cards . '</div>'),
      '#cache' => ['tags' => ['node_list']],
    ];
  }

}
