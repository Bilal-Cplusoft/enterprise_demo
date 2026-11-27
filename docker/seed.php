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
  ensure_field($type, 'body', 'text_with_summary', 'Executive Summary');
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

ensure_vocab('industry', 'Industry');
ensure_vocab('capability', 'Platform Capability');
ensure_vocab('rfp_category', 'RFP Category');

$industries = ensure_terms('industry', [
  'Financial Services',
  'Healthcare & Life Sciences',
  'Manufacturing & B2B',
  'Public Sector',
  'Insurance',
  'Telecommunications',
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

$categories = ensure_terms('rfp_category', [
  'Security & Identity',
  'Content & Experience',
  'Architecture & APIs',
  'Workflow & Governance',
  'Enterprise Integrations',
  'Compliance & UX',
  'Cloud & DevOps',
  'Migration & Delivery',
]);

ensure_node_type('client_reference', 'Client Reference', 'Verified enterprise CMS implementation case study.');
ensure_node_type('rfp_requirement', 'RFP Requirement', 'Mapped RFP compliance matrix item with reference evidence.');
ensure_node_type('executive_brief', 'Executive Brief', 'Architecture blueprint, security pack, or delivery brief.');

ensure_field('client_reference', 'field_industry', 'entity_reference', 'Industry', ['target_type' => 'taxonomy_term'], ['handler' => 'default:taxonomy_term', 'handler_settings' => ['target_bundles' => ['industry' => 'industry']]]);
ensure_field('client_reference', 'field_capabilities', 'entity_reference', 'Capabilities', ['target_type' => 'taxonomy_term'], ['handler' => 'default:taxonomy_term', 'handler_settings' => ['target_bundles' => ['capability' => 'capability']]], -1);
ensure_field('client_reference', 'field_region', 'string', 'Region');
ensure_field('client_reference', 'field_platform', 'string', 'Platform Stack');
ensure_field('client_reference', 'field_portal_type', 'string', 'Portal Type');
ensure_field('client_reference', 'field_users_served', 'string', 'Users Served');
ensure_field('client_reference', 'field_uptime_sla', 'string', 'Measured SLA');
ensure_field('client_reference', 'field_metric_one_value', 'string', 'Primary Metric Value');
ensure_field('client_reference', 'field_metric_one_label', 'string', 'Primary Metric Label');
ensure_field('client_reference', 'field_metric_two_value', 'string', 'Secondary Metric Value');
ensure_field('client_reference', 'field_metric_two_label', 'string', 'Secondary Metric Label');
ensure_field('client_reference', 'field_challenge', 'text_long', 'Business Challenge');
ensure_field('client_reference', 'field_solution', 'text_long', 'Solution Architecture');
ensure_field('client_reference', 'field_reference_contact', 'string', 'Reference Sponsor');
ensure_field('client_reference', 'field_featured', 'boolean', 'Featured on Overview');

ensure_field('rfp_requirement', 'field_req_code', 'string', 'Requirement Code');
ensure_field('rfp_requirement', 'field_rfp_category', 'entity_reference', 'RFP Category', ['target_type' => 'taxonomy_term'], ['handler' => 'default:taxonomy_term', 'handler_settings' => ['target_bundles' => ['rfp_category' => 'rfp_category']]]);
ensure_field('rfp_requirement', 'field_priority', 'string', 'Priority');
ensure_field('rfp_requirement', 'field_compliance_level', 'string', 'Compliance Level');
ensure_field('rfp_requirement', 'field_approach', 'text_long', 'Implementation Approach');
ensure_field('rfp_requirement', 'field_score', 'integer', 'Readiness Score (%)');
ensure_field('rfp_requirement', 'field_evidence_ref', 'entity_reference', 'Evidence Client Reference', ['target_type' => 'node'], ['handler' => 'default:node', 'handler_settings' => ['target_bundles' => ['client_reference' => 'client_reference']]]);

ensure_field('executive_brief', 'field_doc_code', 'string', 'Document Code');
ensure_field('executive_brief', 'field_version', 'string', 'Version');

$workflow = Workflow::load('editorial');
if ($workflow) {
  $plugin = $workflow->getTypePlugin();
  foreach (['client_reference', 'rfp_requirement', 'executive_brief'] as $bundle) {
    $plugin->addEntityTypeAndBundle('node', $bundle);
  }
  $workflow->save();
}

$reviewerRole = Role::load('exec_reviewer') ?: Role::create(['id' => 'exec_reviewer', 'label' => 'Executive Reviewer']);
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
  'edit any client_reference content',
  'edit any rfp_requirement content',
  'edit any executive_brief content',
] as $perm) {
  $reviewerRole->grantPermission($perm);
}
$reviewerRole->save();

$editorRole = Role::load('rfp_editor') ?: Role::create(['id' => 'rfp_editor', 'label' => 'Proposal Editor']);
foreach ([
  'access content',
  'access toolbar',
  'view the administration theme',
  'access content overview',
  'view own unpublished content',
  'create client_reference content',
  'edit own client_reference content',
  'create rfp_requirement content',
  'edit own rfp_requirement content',
  'create executive_brief content',
  'edit own executive_brief content',
  'use editorial transition create_new_draft',
] as $perm) {
  $editorRole->grantPermission($perm);
}
$editorRole->save();

if (!user_load_by_name('exec_reviewer')) {
  User::create([
    'name' => 'exec_reviewer',
    'mail' => 'reviewer@apex-portal.local',
    'pass' => 'ExecDemo!2026',
    'status' => 1,
    'roles' => ['exec_reviewer'],
  ])->save();
}

if (!user_load_by_name('rfp_editor')) {
  User::create([
    'name' => 'rfp_editor',
    'mail' => 'editor@apex-portal.local',
    'pass' => 'EditorDemo!2026',
    'status' => 1,
    'roles' => ['rfp_editor'],
  ])->save();
}

$refsData = [
  [
    'title' => 'Nordic Trust Bank Group',
    'industry' => 'Financial Services',
    'region' => 'EMEA (Stockholm / London)',
    'platform' => 'Drupal Enterprise + Headless JSON:API',
    'portal_type' => 'Wealth & Commercial Banking Portal',
    'users' => '1.8M Customers & 14,000 Advisors',
    'sla' => '99.99%',
    'm1v' => '68%',
    'm1l' => 'Faster Content Time-to-Market',
    'm2v' => '$1.9M/yr',
    'm2l' => 'Legacy License Savings',
    'body' => 'Consolidated 11 legacy regional banking intranets and client wealth portals onto a unified multi-site Drupal platform with FIDO2/OIDC SSO.',
    'challenge' => 'Fragmented legacy portal instances caused 6-week content release cycles, inconsistent compliance disclaimers, and rising licensing overhead.',
    'solution' => 'Implemented multi-site Drupal on Kubernetes with custom advisor moderation workflows, OpenAPI integrations to core banking, and modular design tokens.',
    'contact' => 'Henrik Lindqvist — VP Digital Channels (Reference Call Available)',
    'caps' => ['Multi-Site', 'Headless JSON:API', 'OIDC/SAML SSO', 'Editorial Workflow'],
    'featured' => 1,
    'state' => 'published',
  ],
  [
    'title' => 'Vanguard Health Alliance',
    'industry' => 'Healthcare & Life Sciences',
    'region' => 'North America (Boston / Chicago)',
    'platform' => 'Drupal Cloud Enterprise',
    'portal_type' => 'Clinician Intranet & Provider Portal',
    'users' => '92,000 Clinicians & 4,500 Clinics',
    'sla' => '99.97%',
    'm1v' => '4.3x',
    'm1l' => 'Faster Protocol Discovery',
    'm2v' => '100%',
    'm2l' => 'HIPAA Audit Compliance',
    'body' => 'HIPAA-aligned clinical knowledge hub, policy governance portal, and credentialing self-service for 38 regional hospitals.',
    'challenge' => 'Critical clinical protocols were buried across disconnected silos with no version auditability or mobile shift-ready access.',
    'solution' => 'Deployed Enterprise Media DAM with automated multi-stage clinical review workflows, semantic search, and Okta SAML federation.',
    'contact' => 'Dr. Elena Rostova — Chief Medical Information Officer',
    'caps' => ['Media DAM', 'Editorial Workflow', 'Multi-Site', 'WCAG 2.1 AA'],
    'featured' => 1,
    'state' => 'published',
  ],
  [
    'title' => 'Kestrel Industrial Machinery',
    'industry' => 'Manufacturing & B2B',
    'region' => 'Global (Munich / Detroit / Tokyo)',
    'platform' => 'Drupal Enterprise + B2B Catalog',
    'portal_type' => 'Global B2B Dealer & Spare Parts Portal',
    'users' => '28,000 Global Dealers (19 Languages)',
    'sla' => '99.95%',
    'm1v' => '+34%',
    'm1l' => 'Self-Service Parts Revenue',
    'm2v' => '19',
    'm2l' => 'Localized Storefronts',
    'body' => 'Unified B2B dealer portal combining technical documentation, warranty claims, and SAP S/4HANA real-time spare-parts ordering.',
    'challenge' => 'Dealers navigated 4 disconnected portals across EMEA, APAC, and Americas, resulting in manual order errors and slow warranty turnaround.',
    'solution' => 'Built a 19-language DXP experience with live SAP REST connectors, role-based pricing, and automated dealer onboarding workflows.',
    'contact' => 'Marcus Weber — Global Director of Aftermarket Digital',
    'caps' => ['Multilingual', 'SAP Integration', 'Headless JSON:API', 'Kubernetes HA'],
    'featured' => 1,
    'state' => 'published',
  ],
  [
    'title' => 'Commonwealth Digital Services',
    'industry' => 'Public Sector',
    'region' => 'North America (State Government)',
    'platform' => 'Drupal GovCloud',
    'portal_type' => 'Citizen Licensing & Agency Self-Service',
    'users' => '3.4M Citizens & 6,200 Agency Staff',
    'sla' => '99.98%',
    'm1v' => '100%',
    'm1l' => 'WCAG 2.1 AA Score',
    'm2v' => '62%',
    'm2l' => 'Drop in Call Center Volume',
    'body' => 'Modernized 24 state agency websites and constituent licensing workflows into a WCAG 2.1 AA compliant digital front door.',
    'challenge' => 'Legacy custom portals failed accessibility audits and required engineering intervention for routine form updates.',
    'solution' => 'Implemented reusable Layout Builder templates, conditional Webforms, and FedRAMP-ready audit logging across 24 agencies.',
    'contact' => 'Sandra Alverez — Deputy CIO, Digital Services',
    'caps' => ['WCAG 2.1 AA', 'Multi-Site', 'OIDC/SAML SSO', 'Kubernetes HA'],
    'featured' => 0,
    'state' => 'published',
  ],
  [
    'title' => 'Aegis Mutual Insurance',
    'industry' => 'Insurance',
    'region' => 'UK & Ireland',
    'platform' => 'Drupal 11 Enterprise',
    'portal_type' => 'Broker Extranet & Policyholder Hub',
    'users' => '18,500 Brokers & 650K Policyholders',
    'sla' => '99.96%',
    'm1v' => '3.1x',
    'm1l' => 'Faster Quote Turnaround',
    'm2v' => '84%',
    'm2l' => 'Paperless Policy Delivery',
    'body' => 'Real-time quote-bind-issue broker workspace and policyholder self-service portal integrated with Guidewire PolicyCenter.',
    'challenge' => 'Brokers waited up to 48 hours for endorsements and lacked unified visibility into commission statements and claims status.',
    'solution' => 'Delivered role-segmented dashboard blocks with Guidewire REST synchronization, automated PDF generation, and personalized broker alerts.',
    'contact' => 'Claire Bennett — Head of Broker Platforms (NDA Reference)',
    'caps' => ['Personalization', 'Headless JSON:API', 'Media DAM', 'OIDC/SAML SSO'],
    'featured' => 0,
    'state' => 'published',
  ],
  [
    'title' => 'Solstice Telecom Enterprise',
    'industry' => 'Telecommunications',
    'region' => 'APAC (Singapore / Sydney)',
    'platform' => 'Headless Drupal + Next.js',
    'portal_type' => 'Enterprise B2B Account & SLA Portal',
    'users' => '12,000 Enterprise Accounts',
    'sla' => '99.99%',
    'm1v' => '90%',
    'm1l' => 'Reduction in CMS Dev Tickets',
    'm2v' => '11x',
    'm2l' => 'Deployment Frequency',
    'body' => 'Hybrid headless DXP powering enterprise fiber provisioning tracking, live SLA telemetry, and billing dispute resolution.',
    'challenge' => 'Marketing teams could not update B2B solution pages without engineering sprints, while enterprise clients lacked unified SLA reporting.',
    'solution' => 'Combined Drupal JSON:API content delivery with React microfrontends for live SLA telemetry and segmented enterprise announcements.',
    'contact' => 'Daniel Tan — Head of Enterprise Digital Platforms',
    'caps' => ['Headless JSON:API', 'Personalization', 'Kubernetes HA'],
    'featured' => 0,
    'state' => 'draft',
  ],
];

$refIdByTitle = [];
foreach ($refsData as $item) {
  $capIds = array_map(fn($c) => ['target_id' => $capabilities[$c]], $item['caps']);
  $node = Node::create([
    'type' => 'client_reference',
    'title' => $item['title'],
    'uid' => 1,
    'body' => ['value' => $item['body'], 'format' => 'basic_html'],
    'field_industry' => ['target_id' => $industries[$item['industry']]],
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
    'field_reference_contact' => $item['contact'],
    'field_featured' => $item['featured'],
    'moderation_state' => $item['state'],
  ]);
  $node->save();
  $refIdByTitle[$item['title']] = $node->id();
}

$reqsData = [
  ['RFP-SEC-01', 'Security & Identity', 'Enterprise SSO (SAML 2.0, OIDC, MFA) & Granular RBAC', 'Support federated enterprise identity providers (Okta, Azure Entra ID) with fine-grained role and site-level permissions.', 'Must Have', 'Out-of-the-Box', 'Native SAML 2.0 / OpenID Connect mapped to AD groups with granular permissions and audit trail.', 100, 'Nordic Trust Bank Group'],
  ['RFP-CMS-02', 'Content & Experience', 'No-Code Page Builder, Reusable Sections & Personalization', 'Enable non-technical editors to compose responsive pages, preview variants, and schedule campaigns without deployments.', 'Must Have', 'Out-of-the-Box', 'Layout Builder + branded component blocks paired with role/segment rules.', 100, 'Commonwealth Digital Services'],
  ['RFP-ARCH-03', 'Architecture & APIs', 'Headless Delivery (JSON:API / GraphQL) & Decoupled Extensions', 'Expose structured content via standardized APIs and isolate custom business logic for upgrade safety.', 'Must Have', 'Out-of-the-Box', 'Core JSON:API endpoints (/jsonapi) with decoupled microfrontends and event subscribers.', 100, 'Solstice Telecom Enterprise'],
  ['RFP-GOV-04', 'Workflow & Governance', 'Multi-Stage Approval Workflows & Revision Auditability', 'Enforce legal, compliance, and executive sign-off before publishing policies or RFP collateral.', 'Must Have', 'Out-of-the-Box', 'Content Moderation + Workflows with full revision diffing and role-gated publish transitions.', 100, 'Vanguard Health Alliance'],
  ['RFP-INT-05', 'Enterprise Integrations', 'Bi-Directional ERP, CRM & Core Banking Connectors', 'Integrate seamlessly with SAP S/4HANA, Salesforce, and REST/SOAP endpoints with resilient queueing.', 'High', 'Contributed Module', 'Asynchronous queue workers and REST/OData integration services.', 98, 'Kestrel Industrial Machinery'],
  ['RFP-A11Y-06', 'Compliance & UX', 'WCAG 2.1 Level AA Accessibility & Multilingual Workflows', 'Guarantee keyboard navigation, screen-reader landmarks, high contrast ratios, and 15+ language translation.', 'Must Have', 'Out-of-the-Box', 'Accessible semantic markup paired with Content Translation and XLIFF localization workflows.', 100, 'Commonwealth Digital Services'],
  ['RFP-OPS-07', 'Cloud & DevOps', 'Containerized HA Deployment, Blue-Green & 99.95%+ SLA', 'Run active-active clustered nodes on Kubernetes with automated backups and observability.', 'High', 'Out-of-the-Box', 'Containerized PHP-FPM/Apache + Redis/DB clustering with OPcache and health probes.', 99, 'Nordic Trust Bank Group'],
  ['RFP-MIG-08', 'Migration & Delivery', 'Automated Legacy CMS Content & Asset Migration', 'Migrate 50,000+ documents, URLs, and structured pages with zero broken redirects.', 'High', 'Out-of-the-Box', 'Core Migrate API ETL pipelines with automated 301 redirect mapping and validation.', 97, 'Vanguard Health Alliance'],
];

foreach ($reqsData as $r) {
  Node::create([
    'type' => 'rfp_requirement',
    'title' => $r[2],
    'uid' => 1,
    'field_req_code' => $r[0],
    'field_rfp_category' => ['target_id' => $categories[$r[1]]],
    'body' => ['value' => $r[3], 'format' => 'basic_html'],
    'field_priority' => $r[4],
    'field_compliance_level' => $r[5],
    'field_approach' => ['value' => $r[6], 'format' => 'basic_html'],
    'field_score' => $r[7],
    'field_evidence_ref' => ['target_id' => $refIdByTitle[$r[8]]],
    'moderation_state' => 'published',
  ])->save();
}

$briefsData = [
  ['DOC-ARCH-101', 'v3.2', 'Enterprise CMS Target Reference Architecture Blueprint', 'End-to-end topology covering CDN/WAF, active-active containerized CMS nodes, search indexing, Headless JSON:API, and ERP connectors. Includes RPO < 15m and RTO < 30m disaster recovery runbooks.'],
  ['DOC-REF-204', 'v2.0', 'Audited Client Reference Dossier — Banking, Health & B2B', 'Pre-cleared executive sponsor contacts, quantified business outcomes, and production SLA telemetry for Nordic Trust Bank Group, Vanguard Health Alliance, and Kestrel Industrial Machinery.'],
  ['DOC-SEC-309', 'v4.1', 'Enterprise Security, SOC 2 Type II & GDPR Compliance Pack', 'Completed CAIQ/SIG security responses, TLS 1.3 / AES-256 encryption standards, RBAC governance, and automated container vulnerability scanning controls.'],
  ['DOC-MIG-412', 'v1.8', 'Zero-Disruption Legacy CMS Migration & 16-Week Delivery Plan', 'Structured Migrate API ETL playbook, automated 301 URL redirect preservation, accessibility gating, and sprint-by-sprint MVP delivery schedule.'],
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
  ['id' => 'client_reference_path', 'label' => 'Client Reference Path', 'pattern' => 'references/[node:title]', 'bundle' => 'client_reference'],
  ['id' => 'rfp_requirement_path', 'label' => 'RFP Requirement Path', 'pattern' => 'rfp/[node:field_req_code]', 'bundle' => 'rfp_requirement'],
  ['id' => 'executive_brief_path', 'label' => 'Executive Brief Path', 'pattern' => 'briefs/[node:title]', 'bundle' => 'executive_brief'],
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
  ['Executive Overview', 'internal:/overview', -10],
  ['Client References', 'internal:/references', -8],
  ['RFP Matrix', 'internal:/rfp-matrix', -6],
  ['Executive Briefs', 'internal:/briefs', -4],
  ['JSON:API Feed', 'internal:/jsonapi/node/client_reference', -2],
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
  ->set('name', 'Apex Enterprise DXP')
  ->set('slogan', 'Enterprise CMS & RFP Reference Portal')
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
