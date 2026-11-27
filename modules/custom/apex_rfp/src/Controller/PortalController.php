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
    $users = Html::escape($this->fieldVal($node, 'field_users_served'));
    $metric1Val = Html::escape($this->fieldVal($node, 'field_metric_one_value'));
    $metric1Lbl = Html::escape($this->fieldVal($node, 'field_metric_one_label'));
    $metric2Val = Html::escape($this->fieldVal($node, 'field_metric_two_value'));
    $metric2Lbl = Html::escape($this->fieldVal($node, 'field_metric_two_label'));
    $summary = Html::escape(strip_tags($this->fieldVal($node, 'body')));
    if (strlen($summary) > 155) {
      $summary = substr($summary, 0, 152) . '...';
    }
    $caps = $this->termNames($node, 'field_capabilities');
    $capHtml = '';
    foreach (array_slice($caps, 0, 4) as $cap) {
      $capHtml .= '<span class="apex-tag">' . Html::escape($cap) . '</span>';
    }
    $state = $node->isPublished()
      ? '<span class="apex-badge apex-badge-success">Published</span>'
      : '<span class="apex-badge apex-badge-warn">In Review</span>';

    return '<article class="apex-card">'
      . '<div>'
      . '<div style="display:flex;justify-content:space-between;align-items:center;gap:8px;">'
      . '<span class="apex-badge apex-badge-info">' . $industry . '</span>' . $state
      . '</div>'
      . '<h3>' . $title . '</h3>'
      . '<div class="apex-card-meta">' . $portalType . ' · ' . $platform . '</div>'
      . '<p style="font-size:13px;color:#55576b;margin:0 0 10px;">' . $summary . '</p>'
      . '<div class="apex-metrics-box">'
      . '<div><div class="apex-metric-val">' . $metric1Val . '</div><div class="apex-metric-lbl">' . $metric1Lbl . '</div></div>'
      . '<div><div class="apex-metric-val">' . $metric2Val . '</div><div class="apex-metric-lbl">' . $metric2Lbl . '</div></div>'
      . '</div>'
      . '<div class="apex-tags">' . $capHtml . '</div>'
      . '</div>'
      . '<div style="display:flex;justify-content:space-between;align-items:center;padding-top:10px;border-top:1px solid #e2e4ec;font-size:12px;color:#6b6c7e;">'
      . '<span>SLA: <strong>' . $sla . '</strong> · ' . $users . '</span>'
      . '<a class="apex-btn" href="' . $url . '">View Case Study</a>'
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
    foreach ($reqs as $r) {
      $totalScore += (int) $this->fieldVal($r, 'field_score', '100');
      if ($this->fieldVal($r, 'field_compliance_level') === 'Out-of-the-Box') {
        $oobCount++;
      }
    }
    $avgCompliance = count($reqs) ? round($totalScore / count($reqs), 1) : 100;
    $oobPct = count($reqs) ? (int) round(($oobCount / count($reqs)) * 100) : 100;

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

    $html = '<div class="apex-hero">'
      . '<div>'
      . '<span class="apex-hero-eyebrow">RFP-2026-ENT-048 · ENTERPRISE CMS &amp; DXP DEMO</span>'
      . '<h2>Verified Enterprise CMS Delivery &amp; Referenceable Outcomes</h2>'
      . '<p>Live Drupal 11 portal backed by SQLite, Content Moderation workflows, RBAC, and Headless JSON:API.</p>'
      . '<div style="margin-top:16px;display:flex;gap:10px;flex-wrap:wrap;">'
      . '<a class="apex-btn" href="/references">Explore Client References</a>'
      . '<a class="apex-btn apex-btn-secondary" href="/rfp-matrix">Inspect RFP Compliance Matrix</a>'
      . '<a class="apex-btn apex-btn-secondary" href="/jsonapi/node/client_reference">Live JSON:API Feed</a>'
      . '</div>'
      . '</div>'
      . '<div class="apex-hero-score">'
      . '<div style="font-size:11px;text-transform:uppercase;letter-spacing:0.05em;opacity:0.85;">RFP Readiness Score</div>'
      . '<div class="num">' . $avgCompliance . '%</div>'
      . '<div style="font-size:12px;opacity:0.9;">' . $oobPct . '% Out-of-the-Box Core</div>'
      . '</div>'
      . '</div>'
      . '<div class="apex-kpi-grid">'
      . '<div class="apex-kpi-card"><div class="apex-kpi-label">Verified References</div><div class="apex-kpi-value">' . count($publishedRefs) . ' / ' . count($allRefs) . '</div><div class="apex-kpi-sub">Banking, Health, B2B &amp; Public Sector</div></div>'
      . '<div class="apex-kpi-card"><div class="apex-kpi-label">RFP Requirements Mapped</div><div class="apex-kpi-value">' . count($reqs) . '</div><div class="apex-kpi-sub">' . $avgCompliance . '% Average Compliance Score</div></div>'
      . '<div class="apex-kpi-card"><div class="apex-kpi-label">Production Uptime SLA</div><div class="apex-kpi-value">99.98%</div><div class="apex-kpi-sub">Containerized HA Architecture</div></div>'
      . '<div class="apex-kpi-card"><div class="apex-kpi-label">Solution Briefs</div><div class="apex-kpi-value">' . count($briefs) . '</div><div class="apex-kpi-sub">Architecture, SOC 2 &amp; Migration</div></div>'
      . '</div>'
      . '<div class="apex-section-head">'
      . '<h2 style="margin:0;">Featured Enterprise Client References</h2>'
      . '<a class="apex-btn apex-btn-secondary" href="/references">View All References</a>'
      . '</div>'
      . '<div class="apex-cards-grid">' . $cardsHtml . '</div>';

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
      $cardsHtml = '<div class="apex-card"><p>No client references matched your filter.</p></div>';
    }

    $html = '<form method="get" class="apex-filter-bar">'
      . '<input type="search" name="q" value="' . Html::escape((string) $request->query->get('q', '')) . '" placeholder="Search clients, scope, platforms..." />'
      . '<select name="industry">' . $optionsHtml . '</select>'
      . '<button class="apex-btn" type="submit">Filter</button>'
      . '<a class="apex-btn apex-btn-secondary" href="/references">Reset</a>'
      . '<span style="margin-left:auto;font-size:12px;color:#6b6c7e;">Showing <strong>' . count($filtered) . '</strong> references</span>'
      . '</form>'
      . '<div class="apex-cards-grid">' . $cardsHtml . '</div>';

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
          $refHtml = '<a href="' . Html::escape($refNode->toUrl()->toString()) . '">' . Html::escape($refNode->label()) . '</a>';
        }
      }

      $badgeClass = $compliance === 'Out-of-the-Box' ? 'apex-badge-success' : 'apex-badge-info';
      $rowsHtml .= '<tr>'
        . '<td><strong>' . $code . '</strong></td>'
        . '<td><strong>' . Html::escape($cat) . '</strong><br><span style="font-size:11px;color:#6b6c7e;">' . $priority . '</span></td>'
        . '<td><a href="' . $reqUrl . '"><strong>' . $title . '</strong></a><br><span style="font-size:12px;color:#55576b;">' . $desc . '</span><br><span style="font-size:12px;"><strong>Approach:</strong> ' . $approach . '</span></td>'
        . '<td><span class="apex-badge ' . $badgeClass . '">' . $compliance . '</span></td>'
        . '<td>' . $refHtml . '</td>'
        . '<td><strong>' . $score . '%</strong></td>'
        . '</tr>';
    }

    $optionsHtml = '<option value="">All Categories</option>';
    foreach ($categories as $cat) {
      $sel = ($cat === $catFilter) ? ' selected' : '';
      $optionsHtml .= '<option value="' . Html::escape($cat) . '"' . $sel . '>' . Html::escape($cat) . '</option>';
    }

    $html = '<form method="get" class="apex-filter-bar">'
      . '<select name="category">' . $optionsHtml . '</select>'
      . '<button class="apex-btn" type="submit">Filter</button>'
      . '<a class="apex-btn apex-btn-secondary" href="/rfp-matrix">Reset</a>'
      . '<a class="apex-btn" style="margin-left:auto;" href="/rfp-matrix/export">Export CSV Matrix</a>'
      . '</form>'
      . '<div class="apex-table-wrap"><table class="apex-table">'
      . '<thead><tr><th>Code</th><th>Category</th><th>Requirement &amp; Architecture</th><th>Compliance</th><th>Evidence Reference</th><th>Score</th></tr></thead>'
      . '<tbody>' . $rowsHtml . '</tbody>'
      . '</table></div>'
      . '<p style="font-size:12px;color:#6b6c7e;margin-top:10px;">Showing ' . $count . ' mapped RFP requirements.</p>';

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
      if (strlen($summary) > 180) {
        $summary = substr($summary, 0, 177) . '...';
      }
      $cards .= '<article class="apex-card">'
        . '<div>'
        . '<div style="display:flex;justify-content:space-between;align-items:center;">'
        . '<span class="apex-badge apex-badge-info">' . $docCode . '</span>'
        . '<span class="apex-badge apex-badge-success">' . $version . '</span>'
        . '</div>'
        . '<h3>' . $title . '</h3>'
        . '<p style="font-size:13px;color:#55576b;">' . $summary . '</p>'
        . '</div>'
        . '<div style="padding-top:10px;border-top:1px solid #e2e4ec;">'
        . '<a class="apex-btn" href="' . $url . '">Read Brief</a>'
        . '</div>'
        . '</article>';
    }

    return [
      '#markup' => Markup::create('<div class="apex-cards-grid">' . $cards . '</div>'),
      '#cache' => ['tags' => ['node_list']],
    ];
  }

}
