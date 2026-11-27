<?php

declare(strict_types=1);

use Drupal\block\Entity\Block;
use Drupal\field\Entity\FieldConfig;
use Drupal\field\Entity\FieldStorageConfig;
use Drupal\menu_link_content\Entity\MenuLinkContent;
use Drupal\node\Entity\Node;
use Drupal\node\Entity\NodeType;
use Drupal\pathauto\Entity\PathautoPattern;
use Drupal\taxonomy\Entity\Term;
use Drupal\taxonomy\Entity\Vocabulary;
use Drupal\user\Entity\Role;
use Drupal\user\Entity\User;
use Drupal\workflows\Entity\Workflow;

function ensure_vocab(string $vid, string $name): void {
  if (!Vocabulary::load($vid)) {
    Vocabulary::create(['vid' => $vid, 'name' => $name])->save();
  }
}

function ensure_terms(string $vid, array $names): array {
  $map = [];
  foreach ($names as $name) {
    $existing = \Drupal::entityTypeManager()->getStorage('taxonomy_term')->loadByProperties([
      'vid' => $vid,
      'name' => $name,
    ]);
    if ($existing) {
      $term = reset($existing);
    }
    else {
      $term = Term::create(['vid' => $vid, 'name' => $name]);
      $term->save();
    }
    $map[$name] = $term->id();
  }
  return $map;
}

function ensure_node_type(string $type, string $name, string $desc): void {
  if (!NodeType::load($type)) {
    $nodeType = NodeType::create([
      'type' => $type,
      'name' => $name,
      'description' => $desc,
    ]);
    $nodeType->save();
  }
  ensure_field($type, 'body', 'text_with_summary', 'Overview');
}

function ensure_field(string $bundle, string $fieldName, string $type, string $label, array $storageSettings = [], array $fieldSettings = [], int $cardinality = 1): void {
  if (!FieldStorageConfig::loadByName('node', $fieldName)) {
    FieldStorageConfig::create([
      'field_name' => $fieldName,
      'entity_type' => 'node',
      'type' => $type,
      'cardinality' => $cardinality,
      'settings' => $storageSettings,
    ])->save();
  }
  if (!FieldConfig::loadByName('node', $bundle, $fieldName)) {
    FieldConfig::create([
      'field_name' => $fieldName,
      'entity_type' => 'node',
      'bundle' => $bundle,
      'label' => $label,
      'settings' => $fieldSettings,
    ])->save();
  }
  $displayRepo = \Drupal::service('entity_display.repository');
  $formDisplay = $displayRepo->getFormDisplay('node', $bundle, 'default');
  if (!$formDisplay->getComponent($fieldName)) {
    $formDisplay->setComponent($fieldName, ['weight' => 20])->save();
  }
  $viewDisplay = $displayRepo->getViewDisplay('node', $bundle, 'default');
  if (!$viewDisplay->getComponent($fieldName)) {
    $viewDisplay->setComponent($fieldName, ['label' => 'inline', 'weight' => 20])->save();
  }
}

ensure_vocab('sector', 'Business Sector');
ensure_vocab('capability', 'Platform Capability');
ensure_vocab('control_domain', 'Governance Domain');

$sectors = ensure_terms('sector', [
  'Wealth & Banking',
  'Clinical Operations',
  'Industrial Aftermarket',
  'Civic Services',
  'Commercial Insurance',
  'Enterprise Connectivity',
]);

$capabilities = ensure_terms('capability', [
  'Multi-Site',
  'Headless JSON:API',
  'OIDC/SAML SSO',
  'Editorial Workflow',
  'Media DAM',
  'WCAG 2.1 AA',
  'Kubernetes HA',
  'SAP Integration',
  'Personalization',
  'Multilingual',
]);

$domains = ensure_terms('control_domain', [
  'Identity & Access',
  'Omnichannel Publishing',
  'Headless & APIs',
  'Editorial Governance',
  'ERP & Core Integrations',
  'Accessibility & Localization',
  'Cloud Reliability',
  'Knowledge & Search',
]);

ensure_node_type('business_unit', 'Division Portal', 'Regional or operating unit digital portal.');
ensure_node_type('governance_control', 'Governance Control', 'Enterprise security, compliance, or operational control.');
ensure_node_type('executive_brief', 'Policy Brief', 'Architecture standard, security control pack, or operational runbook.');

ensure_field('business_unit', 'field_sector', 'entity_reference', 'Business Sector', ['target_type' => 'taxonomy_term'], ['handler' => 'default:taxonomy_term', 'handler_settings' => ['target_bundles' => ['sector' => 'sector']]]);
ensure_field('business_unit', 'field_capabilities', 'entity_reference', 'Capabilities', ['target_type' => 'taxonomy_term'], ['handler' => 'default:taxonomy_term', 'handler_settings' => ['target_bundles' => ['capability' => 'capability']]], -1);
ensure_field('business_unit', 'field_region', 'string', 'Region');
ensure_field('business_unit', 'field_platform', 'string', 'Architecture Stack');
ensure_field('business_unit', 'field_portal_type', 'string', 'Portal Role');
ensure_field('business_unit', 'field_users_served', 'string', 'Active Audience');
ensure_field('business_unit', 'field_uptime_sla', 'string', 'Measured Availability');
ensure_field('business_unit', 'field_metric_one_value', 'string', 'Primary Metric Value');
ensure_field('business_unit', 'field_metric_one_label', 'string', 'Primary Metric Label');
ensure_field('business_unit', 'field_metric_two_value', 'string', 'Secondary Metric Value');
ensure_field('business_unit', 'field_metric_two_label', 'string', 'Secondary Metric Label');
ensure_field('business_unit', 'field_challenge', 'text_long', 'Operational Challenge');
ensure_field('business_unit', 'field_solution', 'text_long', 'Platform Implementation');
ensure_field('business_unit', 'field_division_owner', 'string', 'Division Owner');

ensure_field('governance_control', 'field_control_code', 'string', 'Control ID');
ensure_field('governance_control', 'field_control_domain', 'entity_reference', 'Control Domain', ['target_type' => 'taxonomy_term'], ['handler' => 'default:taxonomy_term', 'handler_settings' => ['target_bundles' => ['control_domain' => 'control_domain']]]);
ensure_field('governance_control', 'field_tier', 'string', 'Criticality Tier');
ensure_field('governance_control', 'field_implementation_mode', 'string', 'Execution Mode');
ensure_field('governance_control', 'field_approach', 'text_long', 'Implementation Details');
ensure_field('governance_control', 'field_score', 'integer', 'Adoption Score (%)');
ensure_field('governance_control', 'field_division_unit', 'entity_reference', 'Primary Division', ['target_type' => 'node'], ['handler' => 'default:node', 'handler_settings' => ['target_bundles' => ['business_unit' => 'business_unit']]]);

ensure_field('executive_brief', 'field_doc_code', 'string', 'Document ID');
ensure_field('executive_brief', 'field_version', 'string', 'Revision');

$workflow = Workflow::load('editorial');
if ($workflow) {
  $plugin = $workflow->getTypePlugin();
  foreach (['business_unit', 'governance_control', 'executive_brief'] as $bundle) {
    $plugin->addEntityTypeAndBundle('node', $bundle);
  }
  $workflow->save();
}

$reviewerRole = Role::load('governance_lead') ?: Role::create(['id' => 'governance_lead', 'label' => 'Governance Reviewer']);
foreach ([
  'access content',
  'access toolbar',
  'view the administration theme',
  'access content overview',
  'view any unpublished content',
  'view latest version',
  'use editorial transition create_new_draft',
  'use editorial transition publish',
  'use editorial transition archive',
  'edit any business_unit content',
  'edit any governance_control content',
  'edit any executive_brief content',
] as $perm) {
  $reviewerRole->grantPermission($perm);
}
$reviewerRole->save();

$editorRole = Role::load('content_editor') ?: Role::create(['id' => 'content_editor', 'label' => 'Division Editor']);
foreach ([
  'access content',
  'access toolbar',
  'view the administration theme',
  'access content overview',
  'view own unpublished content',
  'create business_unit content',
  'edit own business_unit content',
  'create governance_control content',
  'edit own governance_control content',
  'create executive_brief content',
  'edit own executive_brief content',
  'use editorial transition create_new_draft',
] as $perm) {
  $editorRole->grantPermission($perm);
}
$editorRole->save();

if (!user_load_by_name('governance_lead')) {
  User::create([
    'name' => 'governance_lead',
    'mail' => 'governance@meridian-hub.local',
    'pass' => 'MeridianGov!2026',
    'status' => 1,
    'roles' => ['governance_lead'],
  ])->save();
}

if (!user_load_by_name('content_editor')) {
  User::create([
    'name' => 'content_editor',
    'mail' => 'editor@meridian-hub.local',
    'pass' => 'MeridianEdit!2026',
    'status' => 1,
    'roles' => ['content_editor'],
  ])->save();
}

$unitsData = [
  [
    'title' => 'Meridian Wealth & Retail Banking',
    'sector' => 'Wealth & Banking',
    'region' => 'EMEA (Stockholm / London)',
    'platform' => 'Multi-Site Core + JSON:API Edge',
    'portal_type' => 'Customer & Advisor Workspace',
    'users' => '1.8M Customers & 14,000 Advisors',
    'sla' => '99.99%',
    'm1v' => '68%',
    'm1l' => 'Faster Content Publishing',
    'm2v' => '$1.9M/yr',
    'm2l' => 'Infrastructure Cost Savings',
    'body' => 'Unified 11 regional banking intranets and client wealth workspaces onto a single multi-tenant digital platform with FIDO2/OIDC single sign-on.',
    'challenge' => 'Disconnected legacy portal instances slowed compliance disclaimer updates to 6-week cycles and created inconsistent advisor experiences.',
    'solution' => 'Consolidated onto a containerized multi-site hub with automated editorial review workflows and real-time OpenAPI connectors to core banking.',
    'owner' => 'Henrik Lindqvist — VP Digital Channels',
    'caps' => ['Multi-Site', 'Headless JSON:API', 'OIDC/SAML SSO', 'Editorial Workflow'],
    'state' => 'published',
  ],
  [
    'title' => 'Meridian Clinical Care Network',
    'sector' => 'Clinical Operations',
    'region' => 'North America (Boston / Chicago)',
    'platform' => 'Enterprise Cloud + Media DAM',
    'portal_type' => 'Clinician Intranet & Protocol Hub',
    'users' => '92,000 Clinicians & 4,500 Clinics',
    'sla' => '99.97%',
    'm1v' => '4.3x',
    'm1l' => 'Faster Protocol Discovery',
    'm2v' => '100%',
    'm2l' => 'HIPAA Policy Auditability',
    'body' => 'HIPAA-aligned clinical knowledge workspace, policy governance repository, and provider credentialing self-service across 38 regional hospitals.',
    'challenge' => 'Critical clinical procedures lived across fragmented file shares with no version sign-off trail or mobile shift-ready navigation.',
    'solution' => 'Deployed centralized Media DAM with multi-stage clinical review workflows, indexed semantic search, and Okta SAML federation.',
    'owner' => 'Dr. Elena Rostova — Chief Medical Information Officer',
    'caps' => ['Media DAM', 'Editorial Workflow', 'Multi-Site', 'WCAG 2.1 AA'],
    'state' => 'published',
  ],
  [
    'title' => 'Meridian Industrial Aftermarket',
    'sector' => 'Industrial Aftermarket',
    'region' => 'Global (Munich / Detroit / Tokyo)',
    'platform' => 'B2B Commerce + SAP Connector',
    'portal_type' => 'Global Dealer & Spare Parts Portal',
    'users' => '28,000 Dealers across 19 Languages',
    'sla' => '99.95%',
    'm1v' => '+34%',
    'm1l' => 'Self-Service Parts Revenue',
    'm2v' => '19',
    'm2l' => 'Localized Regional Hubs',
    'body' => 'Global B2B dealer operations hub uniting engineering schematics, warranty claims, and SAP S/4HANA real-time spare-parts ordering.',
    'challenge' => 'Regional dealers navigated 4 separate portals across EMEA, APAC, and Americas, driving manual order errors and slow warranty approvals.',
    'solution' => 'Launched a 19-language partner portal with live SAP REST connectors, contract price lists, and automated dealer onboarding.',
    'owner' => 'Marcus Weber — Global Director of Aftermarket Digital',
    'caps' => ['Multilingual', 'SAP Integration', 'Headless JSON:API', 'Kubernetes HA'],
    'state' => 'published',
  ],
  [
    'title' => 'Meridian Civic & Regulatory Services',
    'sector' => 'Civic Services',
    'region' => 'North America (Public Programs)',
    'platform' => 'Cloud Gov-Ready Architecture',
    'portal_type' => 'Constituent Licensing & Forms Hub',
    'users' => '3.4M Constituents & 6,200 Staff',
    'sla' => '99.98%',
    'm1v' => '100%',
    'm1l' => 'WCAG 2.1 AA Accessibility',
    'm2v' => '62%',
    'm2l' => 'Drop in Call Center Volume',
    'body' => 'Modernized 24 public-facing service portals and licensing applications into a single accessible digital front door.',
    'challenge' => 'Legacy web applications failed accessibility audits and required engineering deployments for routine form and policy updates.',
    'solution' => 'Standardized reusable page templates, dynamic conditional forms, and immutable audit logging across all 24 service lines.',
    'owner' => 'Sandra Alverez — Deputy Director, Digital Services',
    'caps' => ['WCAG 2.1 AA', 'Multi-Site', 'OIDC/SAML SSO', 'Kubernetes HA'],
    'state' => 'published',
  ],
  [
    'title' => 'Meridian Underwriting & Brokers',
    'sector' => 'Commercial Insurance',
    'region' => 'UK & Ireland (London)',
    'platform' => 'Enterprise Portal + Policy API',
    'portal_type' => 'Broker Extranet & Policyholder Hub',
    'users' => '18,500 Brokers & 650K Policyholders',
    'sla' => '99.96%',
    'm1v' => '3.1x',
    'm1l' => 'Faster Quote Turnaround',
    'm2v' => '84%',
    'm2l' => 'Paperless Policy Delivery',
    'body' => 'Real-time quote-bind-issue broker workspace and policyholder self-service portal synchronized with Guidewire PolicyCenter.',
    'challenge' => 'Independent brokers waited up to 48 hours for policy endorsements and lacked unified visibility into commission statements.',
    'solution' => 'Built role-segmented dashboard workspaces with Guidewire REST synchronization, automated document packs, and targeted alerts.',
    'owner' => 'Claire Bennett — Head of Broker Platforms',
    'caps' => ['Personalization', 'Headless JSON:API', 'Media DAM', 'OIDC/SAML SSO'],
    'state' => 'published',
  ],
  [
    'title' => 'Meridian Enterprise Fiber & Cloud',
    'sector' => 'Enterprise Connectivity',
    'region' => 'APAC (Singapore / Sydney)',
    'platform' => 'Headless CMS + Next.js Edge',
    'portal_type' => 'Enterprise Account & SLA Portal',
    'users' => '12,000 Enterprise Accounts',
    'sla' => '99.99%',
    'm1v' => '90%',
    'm1l' => 'Drop in CMS Dev Tickets',
    'm2v' => '11x',
    'm2l' => 'Release Cadence Increase',
    'body' => 'Hybrid headless account portal powering fiber provisioning tracking, live SLA telemetry, and billing dispute resolution.',
    'challenge' => 'Product marketing teams depended on engineering sprints for solution page updates while enterprise clients lacked unified SLA visibility.',
    'solution' => 'Combined headless JSON:API content delivery with decoupled frontend widgets for live SLA telemetry and targeted announcements.',
    'owner' => 'Daniel Tan — Head of Enterprise Platforms',
    'caps' => ['Headless JSON:API', 'Personalization', 'Kubernetes HA'],
    'state' => 'draft',
  ],
];

$unitIdByTitle = [];
foreach ($unitsData as $item) {
  $capIds = array_map(fn($c) => ['target_id' => $capabilities[$c]], $item['caps']);
  $node = Node::create([
    'type' => 'business_unit',
    'title' => $item['title'],
    'uid' => 1,
    'body' => ['value' => $item['body'], 'format' => 'basic_html'],
    'field_sector' => ['target_id' => $sectors[$item['sector']]],
    'field_capabilities' => $capIds,
    'field_region' => $item['region'],
    'field_platform' => $item['platform'],
    'field_portal_type' => $item['portal_type'],
    'field_users_served' => $item['users'],
    'field_uptime_sla' => $item['sla'],
    'field_metric_one_value' => $item['m1v'],
    'field_metric_one_label' => $item['m1l'],
    'field_metric_two_value' => $item['m2v'],
    'field_metric_two_label' => $item['m2l'],
    'field_challenge' => ['value' => $item['challenge'], 'format' => 'basic_html'],
    'field_solution' => ['value' => $item['solution'], 'format' => 'basic_html'],
    'field_division_owner' => $item['owner'],
    'moderation_state' => $item['state'],
  ]);
  $node->save();
  $unitIdByTitle[$item['title']] = $node->id();
}

$controlsData = [
  ['CTRL-IAM-01', 'Identity & Access', 'Federated SSO (SAML 2.0, OIDC, MFA) & Granular RBAC', 'Centralized authentication across Okta and Entra ID with division-scoped permissions and session policies.', 'Tier 1 Critical', 'Native Platform', 'SAML 2.0 and OpenID Connect identity mapping with automated group-to-role provisioning.', 98, 'Meridian Wealth & Retail Banking'],
  ['CTRL-PUB-02', 'Omnichannel Publishing', 'Visual Page Composition, Reusable Blocks & Segmentation', 'Empower regional editors to assemble responsive pages, preview audience variants, and schedule campaigns.', 'Tier 1 Critical', 'Native Platform', 'Layout Builder templates paired with design system tokens and role-based audience rules.', 94, 'Meridian Civic & Regulatory Services'],
  ['CTRL-API-03', 'Headless & APIs', 'Decoupled Content Delivery (JSON:API) & Event Hooks', 'Serve structured content to web, mobile, and partner portals without coupling frontend releases to core updates.', 'Tier 1 Critical', 'Native Platform', 'Standardized JSON:API endpoints (/jsonapi) with asynchronous webhook dispatchers.', 91, 'Meridian Enterprise Fiber & Cloud'],
  ['CTRL-GOV-04', 'Editorial Governance', 'Multi-Stage Approval Workflows & Revision Auditability', 'Enforce compliance, legal, and division-head sign-off before publishing regulated content or policies.', 'Tier 1 Critical', 'Native Platform', 'Three-stage editorial moderation states with full revision diffs and role-gated publishing.', 96, 'Meridian Clinical Care Network'],
  ['CTRL-ERP-05', 'ERP & Core Integrations', 'Bi-Directional SAP S/4HANA, CRM & Core Banking Sync', 'Synchronize inventory, contract pricing, and customer entitlements with circuit-breaker resilience.', 'Tier 2 High', 'Custom Connector', 'Asynchronous queue workers and REST/OData integration services with retry policies.', 84, 'Meridian Industrial Aftermarket'],
  ['CTRL-UX-06', 'Accessibility & Localization', 'WCAG 2.1 Level AA & 19-Language Translation Pipelines', 'Ensure keyboard navigation, screen-reader landmarks, and parallel regional translation workflows.', 'Tier 1 Critical', 'Native Platform', 'Accessible semantic templates paired with XLIFF localization export and side-by-side review.', 92, 'Meridian Civic & Regulatory Services'],
  ['CTRL-OPS-07', 'Cloud Reliability', 'Active-Active Containerized Orchestration & 99.95%+ SLA', 'Operate stateless application nodes with OPcache, automated backups, and rolling zero-downtime updates.', 'Tier 2 High', 'Native Platform', 'Hardened Apache/PHP containers with health probes and automated database snapshots.', 97, 'Meridian Wealth & Retail Banking'],
  ['CTRL-SRC-08', 'Knowledge & Search', 'Faceted Enterprise Search & Controlled Asset Indexing', 'Deliver sub-150ms search across tens of thousands of clinical, technical, and policy documents.', 'Tier 2 High', 'Custom Connector', 'Indexed taxonomy facets paired with structured metadata extraction and permission trimming.', 86, 'Meridian Clinical Care Network'],
];

foreach ($controlsData as $c) {
  Node::create([
    'type' => 'governance_control',
    'title' => $c[2],
    'uid' => 1,
    'field_control_code' => $c[0],
    'field_control_domain' => ['target_id' => $domains[$c[1]]],
    'body' => ['value' => $c[3], 'format' => 'basic_html'],
    'field_tier' => $c[4],
    'field_implementation_mode' => $c[5],
    'field_approach' => ['value' => $c[6], 'format' => 'basic_html'],
    'field_score' => $c[7],
    'field_division_unit' => ['target_id' => $unitIdByTitle[$c[8]]],
    'moderation_state' => 'published',
  ])->save();
}

$briefsData = [
  ['POL-ARC-101', 'v3.2', 'Global Cloud Topology & High-Availability Standard', 'Production architecture blueprint covering WAF ingress, stateless container scaling, edge caching, Headless JSON:API routing, and RPO < 15m disaster recovery runbooks.'],
  ['POL-SEC-204', 'v4.1', 'Zero-Trust Identity, SOC 2 Type II & GDPR Controls', 'Enterprise security baseline detailing SAML/OIDC federation, TLS 1.3 encryption, least-privilege RBAC governance, and automated vulnerability scanning.'],
  ['POL-UX-309', 'v2.0', 'Enterprise Design System & WCAG 2.1 AA Playbook', 'Shared UI component standards, accessible contrast tokens, semantic landmark rules, and 19-language editorial localization guidelines.'],
  ['POL-INT-412', 'v1.8', 'ERP, Core Banking & Legacy Portal Integration Guide', 'Event-driven integration patterns for SAP S/4HANA, Guidewire, and CRM platforms along with automated URL redirect preservation.'],
];

foreach ($briefsData as $b) {
  Node::create([
    'type' => 'executive_brief',
    'title' => $b[2],
    'uid' => 1,
    'field_doc_code' => $b[0],
    'field_version' => $b[1],
    'body' => ['value' => $b[3], 'format' => 'basic_html'],
    'moderation_state' => 'published',
  ])->save();
}

$patterns = [
  ['id' => 'business_unit_path', 'label' => 'Division Portal Path', 'pattern' => 'units/[node:title]', 'bundle' => 'business_unit'],
  ['id' => 'governance_control_path', 'label' => 'Governance Control Path', 'pattern' => 'controls/[node:field_control_code]', 'bundle' => 'governance_control'],
  ['id' => 'executive_brief_path', 'label' => 'Policy Brief Path', 'pattern' => 'briefs/[node:title]', 'bundle' => 'executive_brief'],
];
foreach ($patterns as $pat) {
  if (!PathautoPattern::load($pat['id'])) {
    PathautoPattern::create([
      'id' => $pat['id'],
      'label' => $pat['label'],
      'type' => 'canonical_entities:node',
      'pattern' => $pat['pattern'],
      'selection_criteria' => [
        'entity_bundle:node' => [
          'id' => 'entity_bundle:node',
          'negate' => FALSE,
          'context_mapping' => ['node' => 'node'],
          'bundles' => [$pat['bundle'] => $pat['bundle']],
        ],
      ],
      'weight' => -5,
    ])->save();
  }
}

$nodes = Node::loadMultiple();
foreach ($nodes as $node) {
  \Drupal::service('pathauto.generator')->updateEntityAlias($node, 'update');
}

$menuLinks = [
  ['Dashboard', 'internal:/overview', -10],
  ['Division Portals', 'internal:/units', -8],
  ['Governance Controls', 'internal:/governance', -6],
  ['Policy Vault', 'internal:/briefs', -4],
  ['Analytics', 'internal:/analytics', -2],
];
foreach ($menuLinks as $link) {
  MenuLinkContent::create([
    'title' => $link[0],
    'link' => ['uri' => $link[1]],
    'menu_name' => 'main',
    'weight' => $link[2],
    'expanded' => TRUE,
  ])->save();
}

\Drupal::configFactory()->getEditable('system.site')
  ->set('name', 'Meridian Digital Hub')
  ->set('slogan', 'Enterprise Workplace & Partner Portal')
  ->set('page.front', '/overview')
  ->save();

$themeBlocks = [
  ['id' => 'apex_theme_main_menu', 'plugin' => 'system_menu_block:main', 'region' => 'primary_menu', 'weight' => 0, 'settings' => ['label' => 'Main navigation', 'label_display' => '0', 'level' => 1, 'depth' => 1]],
  ['id' => 'apex_theme_messages', 'plugin' => 'system_messages_block', 'region' => 'highlighted', 'weight' => 0, 'settings' => ['label' => 'Status messages', 'label_display' => '0']],
  ['id' => 'apex_theme_content', 'plugin' => 'system_main_block', 'region' => 'content', 'weight' => 0, 'settings' => ['label' => 'Main page content', 'label_display' => '0']],
];
foreach ($themeBlocks as $tb) {
  if (!Block::load($tb['id'])) {
    Block::create([
      'id' => $tb['id'],
      'theme' => 'apex_theme',
      'plugin' => $tb['plugin'],
      'region' => $tb['region'],
      'weight' => $tb['weight'],
      'settings' => $tb['settings'],
    ])->save();
  }
}
