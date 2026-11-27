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

  private function renderReferenceCard(Node $node): string {
    $title = Html::escape($node->label());
    $url = Html::escape($node->toUrl()->toString());
    $industry = Html::escape($this->termName($node, 'field_industry'));
    $portalType = Html::escape($this->fieldVal($node, 'field_portal_type'));
    $platform = Html::escape($this->fieldVal($node, 'field_platform'));
    $sla = Html::escape($this->fieldVal($node, 'field_uptime_sla', '99.98%'));
    $metric1Val = Html::escape($this->fieldVal($node, 'field_metric_one_value'));
    $metric1Lbl = Html::escape($this->fieldVal($node, 'field_metric_one_label'));
    $metric2Val = Html::escape($this->fieldVal($node, 'field_metric_two_value'));
    $metric2Lbl = Html::escape($this->fieldVal($node, 'field_metric_two_label'));
    $summary = Html::escape(strip_tags($this->fieldVal($node, 'body')));

    $caps = $this->termNames($node, 'field_capabilities');
    $capHtml = '';
    foreach (array_slice($caps, 0, 3) as $cap) {
      $capHtml .= '<span class="ax-cap-chip">' . Html::escape($cap) . '</span>';
    }
    if (count($caps) > 3) {
      $capHtml .= '<span class="ax-cap-chip">+' . (count($caps) - 3) . '</span>';
    }

    $state = $node->isPublished()
      ? '<span class="ax-pill ax-pill-green">Verified</span>'
      : '<span class="ax-pill ax-pill-amber">In Review</span>';

    return '<article class="ax-card">'
      . '<div>'
      . '<div class="ax-card-top">'
      . '<span class="ax-pill ax-pill-blue">' . $industry . '</span>' . $state
      . '</div>'
      . '<h3>' . $title . '</h3>'
      . '<div class="ax-card-sub">' . $portalType . ' · ' . $platform . '</div>'
      . '<p class="ax-card-desc">' . $summary . '</p>'
      . '<div class="ax-metrics-pair">'
      . '<div><div class="ax-metric-val">' . $metric1Val . '</div><div class="ax-metric-lbl">' . $metric1Lbl . '</div></div>'
      . '<div><div class="ax-metric-val">' . $metric2Val . '</div><div class="ax-metric-lbl">' . $metric2Lbl . '</div></div>'
      . '</div>'
      . '<div class="ax-cap-list">' . $capHtml . '</div>'
      . '</div>'
      . '<div class="ax-card-foot">'
      . '<span>Production SLA <strong>' . $sla . '</strong></span>'
      . '<a class="ax-btn ax-btn-primary" href="' . $url . '">Case Study</a>'
      . '</div>'
      . '</article>';
  }

  public function overview(): array {
    $allRefs = $this->loadNodes('client_reference', FALSE);
    $publishedRefs = array_filter($allRefs, fn(Node $n) => $n->isPublished());
    $reqs = $this->loadNodes('rfp_requirement', TRUE);
    $briefs = $this->loadNodes('executive_brief', TRUE);

    $totalScore = 0;
    $oobCount = 0;
    $catTotals = [];
    foreach ($reqs as $r) {
      $score = (int) $this->fieldVal($r, 'field_score', '100');
      $totalScore += $score;
      if ($this->fieldVal($r, 'field_compliance_level') === 'Out-of-the-Box') {
        $oobCount++;
      }
      $cat = $this->termName($r, 'field_rfp_category') ?: 'General';
      $catTotals[$cat][] = $score;
    }
    $avgCompliance = count($reqs) ? round($totalScore / count($reqs), 1) : 100;
    $oobPct = count($reqs) ? (int) round(($oobCount / count($reqs)) * 100) : 100;

    $domainBarsHtml = '';
    foreach (array_slice($catTotals, 0, 5, TRUE) as $cat => $scores) {
      $avg = round(array_sum($scores) / count($scores), 1);
      $domainBarsHtml .= '<div class="ax-prog-row">'
        . '<div class="ax-prog-meta"><span>' . Html::escape($cat) . '</span><span>' . $avg . '%</span></div>'
        . '<div class="ax-prog-track"><div class="ax-prog-fill" style="width:' . $avg . '%"></div></div>'
        . '</div>';
    }

    $featured = [];
    foreach ($publishedRefs as $ref) {
      if ($this->fieldVal($ref, 'field_featured') === '1') {
        $featured[] = $ref;
      }
    }
    if (empty($featured)) {
      $featured = array_slice($publishedRefs, 0, 3);
    }

    $cardsHtml = '';
    foreach (array_slice($featured, 0, 3) as $ref) {
      $cardsHtml .= $this->renderReferenceCard($ref);
    }

    $draftCount = count($allRefs) - count($publishedRefs);

    $html = '<section class="ax-hero">'
      . '<div>'
      . '<span class="ax-hero-eyebrow">RFP-2026-ENT-048 · Meridian Global Evaluation</span>'
      . '<h1 id="axHeroTitle">Verified Enterprise CMS Delivery &amp; Referenceable Outcomes</h1>'
      . '<p id="axHeroLead" class="ax-hero-lead">Audited multi-site deployments, zero-trust identity federation, editorial governance workflows, and guaranteed production SLAs across Banking, Healthcare, and Global B2B.</p>'
      . '<div class="ax-persona-tabs" role="tablist">'
      . '<button type="button" class="ax-persona-btn active" onclick="axSwitchPersona(this, \'procurement\')">Procurement Committee</button>'
      . '<button type="button" class="ax-persona-btn" onclick="axSwitchPersona(this, \'cio\')">CIO &amp; Architecture</button>'
      . '<button type="button" class="ax-persona-btn" onclick="axSwitchPersona(this, \'dx\')">Digital Experience Lead</button>'
      . '</div>'
      . '<div class="ax-hero-ctas">'
      . '<a class="ax-btn ax-btn-white" href="/references">Explore Client References</a>'
      . '<a class="ax-btn ax-btn-glass" href="/rfp-matrix">Inspect Compliance Matrix</a>'
      . '</div>'
      . '</div>'
      . '<aside class="ax-scorecard">'
      . '<div class="ax-scorecard-lbl">Overall RFP Readiness</div>'
      . '<div class="ax-scorecard-num">' . $avgCompliance . '%</div>'
      . '<ul class="ax-scorecard-list">'
      . '<li><span>Out-of-the-Box Fit</span><strong>' . $oobPct . '%</strong></li>'
      . '<li><span>Verified References</span><strong>' . count($publishedRefs) . ' Clients</strong></li>'
      . '<li><span>Measured Uptime SLA</span><strong>99.98%</strong></li>'
      . '<li><span>Pending Review Queue</span><strong>' . $draftCount . ' Item</strong></li>'
      . '</ul>'
      . '</aside>'
      . '</section>'
      . '<section class="ax-kpi-grid">'
      . '<div class="ax-kpi-card"><div class="ax-kpi-label">Verified References</div><div class="ax-kpi-val">' . count($publishedRefs) . ' / ' . count($allRefs) . '</div><div class="ax-kpi-sub">Banking, Health &amp; B2B</div></div>'
      . '<div class="ax-kpi-card"><div class="ax-kpi-label">RFP Requirements</div><div class="ax-kpi-val">' . count($reqs) . '</div><div class="ax-kpi-sub">' . $avgCompliance . '% Avg Readiness</div></div>'
      . '<div class="ax-kpi-card"><div class="ax-kpi-label">Production Uptime</div><div class="ax-kpi-val">99.98%</div><div class="ax-kpi-sub">Active-Active Cloud HA</div></div>'
      . '<div class="ax-kpi-card"><div class="ax-kpi-label">Solution Briefs</div><div class="ax-kpi-val">' . count($briefs) . '</div><div class="ax-kpi-sub">Architecture &amp; SOC 2</div></div>'
      . '</section>'
      . '<section class="ax-two-col">'
      . '<div class="ax-panel">'
      . '<div class="ax-panel-head"><h2>Compliance Readiness by Domain</h2><a class="ax-btn ax-btn-outline" href="/rfp-matrix">Full Matrix</a></div>'
      . $domainBarsHtml
      . '</div>'
      . '<div class="ax-panel">'
      . '<div class="ax-panel-head"><h2>Enterprise Governance &amp; APIs</h2><a class="ax-btn ax-btn-outline" href="/admin/content">Open Console</a></div>'
      . '<div class="ax-gov-list">'
      . '<div class="ax-gov-item"><div><strong>Editorial Approval Workflow</strong><span>' . count($publishedRefs) . ' Published · ' . $draftCount . ' In Review (Solstice Telecom)</span></div><span class="ax-pill ax-pill-green">Active</span></div>'
      . '<div class="ax-gov-item"><div><strong>Role-Based Access Control</strong><span>Site Admin, Executive Reviewer &amp; Proposal Editor</span></div><span class="ax-pill ax-pill-blue">RBAC Ready</span></div>'
      . '<div class="ax-gov-item"><div><strong>Headless Content Delivery</strong><span>Live JSON:API feed for omnichannel frontends</span></div><a class="ax-pill ax-pill-slate" href="/jsonapi/node/client_reference" style="text-decoration:none;">Inspect API</a></div>'
      . '</div>'
      . '</div>'
      . '</section>'
      . '<div class="ax-section-head">'
      . '<h2>Featured Enterprise Client References</h2>'
      . '<a class="ax-btn ax-btn-outline" href="/references">View All ' . count($allRefs) . ' References</a>'
      . '</div>'
      . '<section class="ax-cards-grid">' . $cardsHtml . '</section>'
      . '<script>'
      . 'function axSwitchPersona(btn, key){'
      . 'document.querySelectorAll(".ax-persona-btn").forEach(function(b){b.classList.remove("active");});'
      . 'btn.classList.add("active");'
      . 'var t=document.getElementById("axHeroTitle"), l=document.getElementById("axHeroLead");'
      . 'if(key==="procurement"){t.textContent="Verified Enterprise CMS Delivery & Referenceable Outcomes";l.textContent="Audited multi-site deployments, zero-trust identity federation, editorial governance workflows, and guaranteed production SLAs across Banking, Healthcare, and Global B2B.";}'
      . 'else if(key==="cio"){t.textContent="Composable Cloud-Native Architecture Without Vendor Lock-In";l.textContent="Decoupled JSON:API delivery, SAML 2.0 / OIDC SSO federation, WCAG 2.1 AA compliance, and containerized high-availability orchestration.";}'
      . 'else{t.textContent="Omnichannel Authoring, Governance & Rapid Site Assembly";l.textContent="No-code Layout Builder composition, reusable component libraries, 19-language localization workflows, and multi-stage editorial sign-off.";}'
      . '}'
      . '</script>';

    return [
      '#markup' => Markup::create($html),
      '#cache' => ['tags' => ['node_list']],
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
      $cardsHtml .= $this->renderReferenceCard($ref);
    }
    if ($cardsHtml === '') {
      $cardsHtml = '<div class="ax-panel"><p>No client references matched your filter.</p></div>';
    }

    $html = '<div class="ax-section-head"><h2>Client References &amp; Case Studies</h2></div>'
      . '<form method="get" class="ax-filter-bar">'
      . '<input type="search" name="q" value="' . Html::escape((string) $request->query->get('q', '')) . '" placeholder="Search clients, scope, platforms..." />'
      . '<select name="industry">' . $optionsHtml . '</select>'
      . '<button class="ax-btn ax-btn-primary" type="submit">Apply Filter</button>'
      . '<a class="ax-btn ax-btn-outline" href="/references">Reset</a>'
      . '<span style="margin-left:auto;font-size:12px;color:#64748b;">Showing <strong>' . count($filtered) . '</strong> enterprise references</span>'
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

      $badgeClass = $compliance === 'Out-of-the-Box' ? 'ax-pill-green' : 'ax-pill-blue';
      $rowsHtml .= '<tr>'
        . '<td><strong>' . $code . '</strong></td>'
        . '<td><strong>' . Html::escape($cat) . '</strong><br><span style="font-size:11px;color:#64748b;">' . $priority . '</span></td>'
        . '<td><a href="' . $reqUrl . '" style="font-weight:700;text-decoration:none;">' . $title . '</a><br><span style="font-size:12px;color:#475569;">' . $desc . '</span><br><span style="font-size:12px;color:#0f172a;"><strong>Approach:</strong> ' . $approach . '</span></td>'
        . '<td><span class="ax-pill ' . $badgeClass . '">' . $compliance . '</span></td>'
        . '<td>' . $refHtml . '</td>'
        . '<td><strong>' . $score . '%</strong></td>'
        . '</tr>';
    }

    $optionsHtml = '<option value="">All Categories</option>';
    foreach ($categories as $cat) {
      $sel = ($cat === $catFilter) ? ' selected' : '';
      $optionsHtml .= '<option value="' . Html::escape($cat) . '"' . $sel . '>' . Html::escape($cat) . '</option>';
    }

    $html = '<div class="ax-section-head"><h2>RFP Compliance &amp; Capability Matrix</h2></div>'
      . '<form method="get" class="ax-filter-bar">'
      . '<select name="category">' . $optionsHtml . '</select>'
      . '<button class="ax-btn ax-btn-primary" type="submit">Filter</button>'
      . '<a class="ax-btn ax-btn-outline" href="/rfp-matrix">Reset</a>'
      . '<a class="ax-btn ax-btn-outline" style="margin-left:auto;" href="/rfp-matrix/export">Export CSV Matrix</a>'
      . '</form>'
      . '<div class="ax-table-wrap"><table class="ax-table">'
      . '<thead><tr><th>Code</th><th>Category</th><th>Requirement &amp; Architecture</th><th>Compliance</th><th>Evidence Reference</th><th>Score</th></tr></thead>'
      . '<tbody>' . $rowsHtml . '</tbody>'
      . '</table></div>'
      . '<p style="font-size:12px;color:#64748b;margin-top:12px;">Showing ' . $count . ' mapped RFP requirements.</p>';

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
      $cards .= '<article class="ax-card">'
        . '<div>'
        . '<div class="ax-card-top">'
        . '<span class="ax-pill ax-pill-blue">' . $docCode . '</span>'
        . '<span class="ax-pill ax-pill-green">' . $version . '</span>'
        . '</div>'
        . '<h3>' . $title . '</h3>'
        . '<p class="ax-card-desc">' . $summary . '</p>'
        . '</div>'
        . '<div class="ax-card-foot">'
        . '<span>Verified Proposal Collateral</span>'
        . '<a class="ax-btn ax-btn-primary" href="' . $url . '">Read Brief</a>'
        . '</div>'
        . '</article>';
    }

    return [
      '#markup' => Markup::create('<div class="ax-section-head"><h2>Solution Briefs &amp; Architecture Vault</h2></div><div class="ax-cards-grid">' . $cards . '</div>'),
      '#cache' => ['tags' => ['node_list']],
    ];
  }

}
