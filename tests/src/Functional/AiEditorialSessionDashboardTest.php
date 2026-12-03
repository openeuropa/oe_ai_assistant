<?php

declare(strict_types=1);

namespace Drupal\Tests\oe_ai_assistant\Functional;

use Drupal\Core\Url;
use Drupal\file\Entity\File;
use Drupal\media\Entity\Media;

/**
 * Functional tests for the AI editorial session admin UI.
 */
class AiEditorialSessionDashboardTest extends AiEditorialSessionBrowserTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['views'];

  /**
   * Tests the dashboard renders the expected listing and operations.
   */
  public function testDashboard(): void {
    $user = $this->drupalCreateUser([
      'access administration pages',
      'access content overview',
      'administer ai editorial sessions',
    ]);
    $this->drupalLogin($user);

    $node = $this->createPublishedNode('oe_news', 'Linked node');
    $session = $this->createSession($user, $node);

    $this->drupalGet(Url::fromRoute('entity.ai_editorial_session.collection'));

    $this->assertSession()->statusCodeEquals(200);
    $this->assertSession()->pageTextContains('AI Editorial Sessions');
    $this->assertSession()->pageTextContains('AI assistant can make mistakes. Please double-check responses.');
    $this->assertSession()->pageTextContains('Add new session');
    $this->assertSession()->pageTextContains('Session');
    $this->assertSession()->pageTextContains('Type');
    $this->assertSession()->pageTextContains('Target');
    $this->assertSession()->pageTextContains('Node');
    $this->assertSession()->pageTextContains('Initiated by');
    $this->assertSession()->pageTextContains('Status');
    $this->assertSession()->pageTextContains('Created');
    $this->assertSession()->pageTextContains('Changed');
    $this->assertSession()->pageTextContains($session->label());
    // Human readable labels, never machine names.
    $this->assertSession()->pageTextContains('News');
    $this->assertSession()->pageTextContains('Content creation');
    $this->assertSession()->pageTextContains('Active');
    $this->assertSession()->pageTextNotContains('content_creation');
    $this->assertSession()->linkExists('Continue');
    $this->assertSession()->linkByHrefExists($session->toUrl('canonical')->toString());
    $this->assertSession()->linkExists('Delete');
    // The node column links to the session's node (not moderated: canonical).
    $this->assertSession()->linkExists('Linked node');
    $this->assertSession()->linkByHrefExists($node->toUrl('canonical')->toString());
    // The region-less session template only applies on the session route.
    $this->assertSession()->responseNotContains('oe-ai-session-page');

    $this->clickLink('Continue');
    $this->assertSession()->statusCodeEquals(200);
    $this->assertSame($session->toUrl('canonical', ['absolute' => TRUE])->toString(), $this->getUrl());
    $this->assertSessionAppPage('oe_news', (string) $session->id());
  }

  /**
   * Tests the core media overview scopes context documents by session.
   */
  public function testMediaOverviewScopesContextDocumentsBySession(): void {
    $owner = $this->drupalCreateUser(['use oe ai assistant', 'access media overview']);
    $outsider = $this->drupalCreateUser(['access media overview']);

    $session = $this->createSession($owner);
    $file = File::create(['uri' => 'public://context.txt', 'filename' => 'context.txt', 'status' => 1]);
    file_put_contents('public://context.txt', 'contents');
    $file->save();
    $media = Media::create([
      'bundle' => 'ai_context_document',
      'name' => 'context.txt',
      'status' => 1,
      'oe_ai_context_document' => ['target_id' => $file->id()],
      'oe_ai_session' => ['target_id' => $session->id()],
    ]);
    $media->save();

    $this->drupalLogin($owner);
    $this->drupalGet('admin/content/media');
    $this->assertSession()->statusCodeEquals(200);
    $this->assertSession()->pageTextContains('context.txt');

    $this->drupalLogin($outsider);
    $this->drupalGet('admin/content/media');
    $this->assertSession()->statusCodeEquals(200);
    $this->assertSession()->pageTextNotContains('context.txt');
  }

  /**
   * The same sanitized notice is exposed on every editorial session surface.
   */
  public function testTransparencyNoticeIsSharedAcrossSessionSurfaces(): void {
    $configured_notice = '<strong>AI-generated content</strong>. <a href="https://example.com/policy">Read our policy</a>. <u>Unsupported</u>';
    $sanitized_notice = '<strong>AI-generated content</strong>. <a href="https://example.com/policy">Read our policy</a>. Unsupported';
    $this->config('oe_ai_assistant.settings')
      ->set('transparency_notice', $configured_notice)
      ->save();

    $user = $this->drupalCreateUser([
      'access administration pages',
      'access content overview',
      'administer ai editorial sessions',
      'create oe_news content',
    ]);
    $session = $this->createSession($user);
    $this->drupalLogin($user);

    $this->drupalGet(Url::fromRoute('entity.ai_editorial_session.add_page'));
    $this->assertSession()->responseContains($sanitized_notice);
    $this->assertSession()->responseNotContains('<u>Unsupported</u>');
    $this->assertSession()->responseHeaderContains('X-Drupal-Cache-Tags', 'config:oe_ai_assistant.settings');

    $this->drupalGet(Url::fromRoute('entity.ai_editorial_session.collection'));
    $this->assertSession()->responseContains($sanitized_notice);
    $this->assertSession()->responseNotContains('<u>Unsupported</u>');
    $this->assertSession()->responseHeaderContains('X-Drupal-Cache-Tags', 'config:oe_ai_assistant.settings');

    $this->drupalGet($session->toUrl('canonical'));
    $this->assertSession()->responseContains('"disclaimer":' . json_encode(
      $sanitized_notice,
      JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT,
    ));
    $this->assertSession()->responseNotContains('<u>Unsupported</u>');
    $this->assertSession()->responseHeaderContains('X-Drupal-Cache-Tags', 'config:oe_ai_assistant.settings');

    // Saving a new notice invalidates the config cache tag carried by the
    // surfaces, so a reload shows the updated value and drops the old one.
    $this->config('oe_ai_assistant.settings')
      ->set('transparency_notice', 'Updated notice.')
      ->save();

    $this->drupalGet(Url::fromRoute('entity.ai_editorial_session.add_page'));
    $this->assertSession()->pageTextContains('Updated notice.');
    $this->assertSession()->responseNotContains($sanitized_notice);

    $this->drupalGet(Url::fromRoute('entity.ai_editorial_session.collection'));
    $this->assertSession()->pageTextContains('Updated notice.');
    $this->assertSession()->responseNotContains($sanitized_notice);
    $this->assertSession()->responseHeaderContains('X-Drupal-Cache-Tags', 'config:oe_ai_assistant.settings');

    $this->drupalGet($session->toUrl('canonical'));
    $this->assertSession()->responseContains('"disclaimer":"Updated notice."');
  }

  /**
   * Tests the admin parent routes for content and configuration.
   */
  public function testAdminStructure(): void {
    $user = $this->drupalCreateUser([
      'access administration pages',
      'access content overview',
      'administer ai editorial sessions',
    ]);
    $this->drupalLogin($user);

    $this->drupalGet(Url::fromRoute('system.admin_content'));
    $this->assertSession()->statusCodeEquals(200);

    $this->drupalGet(Url::fromRoute('entity.ai_editorial_session.collection'));
    $this->assertSession()->statusCodeEquals(200);
    $this->assertSession()->pageTextContains('AI Editorial Sessions');

    $admin_settings_url = Url::fromRoute('oe_ai_assistant.admin_settings');
    $dashboard_url = Url::fromRoute('entity.ai_editorial_session.collection');

    $this->drupalGet(Url::fromRoute('system.admin_config'));
    $this->assertSession()->statusCodeEquals(200);
    $this->assertSession()->pageTextContains('AI Editorial tools');
    $this->assertSession()->pageTextContains('AI Editorial Sessions');
    $this->assertSession()->linkExists('AI Editorial Sessions');
    $this->assertSession()->linkByHrefExists($dashboard_url->toString());

    $this->drupalGet($admin_settings_url);
    $this->assertSession()->statusCodeEquals(200);
    $this->assertSession()->pageTextContains('AI Editorial Tools');
    $this->assertSession()->pageTextContains('AI Editorial Sessions');
    $this->assertSession()->pageTextContains('List and manage AI editorial sessions.');
    $this->assertSession()->linkExists('AI Editorial Sessions');
    $this->assertSession()->linkByHrefExists($dashboard_url->toString());
  }

  /**
   * Tests that administrators can configure the transparency notice.
   */
  public function testTransparencyNoticeSettings(): void {
    $user = $this->drupalCreateUser([
      'access administration pages',
      'administer ai editorial sessions',
    ]);
    $this->drupalLogin($user);

    $settings_url = Url::fromRoute('oe_ai_assistant.admin_settings.configuration');
    $this->drupalGet($settings_url);

    $this->assertSession()->statusCodeEquals(200);
    $this->assertSession()->fieldExists('transparency_notice');
    $this->assertSession()->pageTextContains('Allowed HTML tags: <b> <i> <a> <strong> <em>. Other tags will be removed.');

    $notice = 'Tom & Jerry: <strong>AI-generated content</strong>. <a href="https://example.com/policy"  title="Read our policy">Read our policy</a>.';
    $this->submitForm(['transparency_notice' => $notice], 'Save configuration');

    $this->assertSession()->pageTextContains('The configuration options have been saved.');
    $this->assertSame(
      $notice,
      $this->config('oe_ai_assistant.settings')->get('transparency_notice')
    );
  }

  /**
   * Tests that the settings form saves notices as browsers submit them.
   */
  public function testTransparencyNoticeSettingsAcceptsBrowserInput(): void {
    $user = $this->drupalCreateUser([
      'access administration pages',
      'administer ai editorial sessions',
    ]);
    $this->drupalLogin($user);

    $notices = [
      // Browsers submit textarea line breaks as CRLF.
      "Line one.\r\nLine two.\r\n",
      'Caf&eacute; &quot;AI&quot; &#8364;',
      "<STRONG>AI</STRONG> <a href='https://example.com/policy'>policy</a>",
      '<strong>Unclosed notice',
      'Answers may take < 5 s',
      'We <3 AI',
      'Trailing <',
    ];
    foreach ($notices as $notice) {
      $this->drupalGet(Url::fromRoute('oe_ai_assistant.admin_settings.configuration'));
      $this->submitForm(['transparency_notice' => $notice], 'Save configuration');

      $this->assertSession()->pageTextContains('The configuration options have been saved.');
      $this->assertSame(
        $notice,
        $this->config('oe_ai_assistant.settings')->get('transparency_notice')
      );
    }
  }

  /**
   * Tests that unclosed notice tags are closed on the dashboard and add form.
   */
  public function testTransparencyNoticeClosesUnclosedTags(): void {
    $this->config('oe_ai_assistant.settings')
      ->set('transparency_notice', '<strong>AI notice')
      ->save();

    $user = $this->drupalCreateUser([
      'access administration pages',
      'access content overview',
      'administer ai editorial sessions',
      'create oe_news content',
    ]);
    $this->drupalLogin($user);

    $this->drupalGet(Url::fromRoute('entity.ai_editorial_session.add_page'));
    $this->assertSession()->responseContains('<strong>AI notice</strong>');

    $this->drupalGet(Url::fromRoute('entity.ai_editorial_session.collection'));
    $this->assertSession()->responseContains('<strong>AI notice</strong>');
  }

  /**
   * Tests that the transparency notice settings route requires permission.
   */
  public function testTransparencyNoticeSettingsAccess(): void {
    $this->drupalGet(Url::fromRoute('oe_ai_assistant.admin_settings.configuration'));
    $this->assertSession()->statusCodeEquals(403);

    $this->drupalLogin($this->drupalCreateUser(['access administration pages']));
    $this->drupalGet(Url::fromRoute('oe_ai_assistant.admin_settings.configuration'));
    $this->assertSession()->statusCodeEquals(403);
  }

  /**
   * Tests the collection route can be accessed with the overview permission.
   */
  public function testDashboardAccessWithOverviewPermission(): void {
    $user = $this->drupalCreateUser([
      'use oe ai assistant',
      'view_update own sessions',
      'access content',
    ]);
    $owner = $this->drupalCreateUser();

    $this->createPublishedNode('oe_news', 'Visible node');
    $hidden_node = $this->drupalCreateNode([
      'type' => 'oe_news',
      'title' => 'Hidden node',
      'status' => 0,
    ]);

    $owned_session = $this->createSession($user, $hidden_node);
    $owned_session->set('label', 'Owned session');
    $owned_session->save();
    $private_session = $this->createSession($owner);
    $private_session->set('label', 'Private session');
    $private_session->save();

    $hidden_session = $this->createSession($owner, $hidden_node);
    $hidden_session->set('label', 'Hidden session');
    $hidden_session->save();

    $this->assertTrue($owned_session->access('view', $user));
    $this->assertFalse($private_session->access('view', $user));
    $this->assertFalse($hidden_session->access('view', $user));

    $this->drupalLogin($user);

    $this->drupalGet(Url::fromRoute('entity.ai_editorial_session.collection'));
    $this->assertSession()->statusCodeEquals(200);
    $this->assertSession()->pageTextContains('AI Editorial Sessions');
    $this->assertSession()->pageTextContains('Owned session');
    $this->assertSession()->pageTextNotContains('Private session');
    $this->assertSession()->pageTextNotContains('Hidden session');

    $this->drupalLogout();

    $user = $this->drupalCreateUser();
    $this->drupalLogin($user);

    $this->drupalGet(Url::fromRoute('entity.ai_editorial_session.collection'));
    $this->assertSession()->statusCodeEquals(403);
  }

  /**
   * Tests the session route renders the AI Assistant app and checks access.
   */
  public function testSessionPageRendersAppAndChecksAccess(): void {
    $owner = $this->drupalCreateUser([
      'use oe ai assistant',
      'view_update own sessions',
      'access content',
    ]);
    $other_user = $this->drupalCreateUser([
      'use oe ai assistant',
      'view_update own sessions',
      'access content',
    ]);

    $session = $this->createSession($owner);

    $this->drupalLogin($owner);
    $this->drupalGet($session->toUrl('canonical'));
    $this->assertSession()->statusCodeEquals(200);
    $this->assertSessionAppPage('oe_news', (string) $session->id());

    $this->drupalLogin($other_user);
    $this->drupalGet($session->toUrl('canonical'));
    $this->assertSession()->statusCodeEquals(403);
    $this->assertSession()->elementNotExists('css', '#oe-ai-assistant[data-ai-app]');
  }

  /**
   * Tests that empty editorial context vocabularies bootstrap as empty lists.
   */
  public function testSessionPageRendersEmptyEditorialContextOptions(): void {
    $this->deleteEditorialContextTerms();
    $owner = $this->drupalCreateUser([
      'use oe ai assistant',
      'view_update own sessions',
      'access content',
    ]);
    $session = $this->createSession($owner);

    $this->drupalLogin($owner);
    $this->drupalGet($session->toUrl('canonical'));

    $this->assertSession()->statusCodeEquals(200);
    $this->assertSession()->responseContains('"tone":{"enabled":true,"options":[]');
    $this->assertSession()->responseContains('"documents":{"enabled":true,"extensions":["txt","doc","docx","pdf","md"]}');
    $this->assertSession()->responseNotContains('oe_ai_prompt');
  }

  /**
   * Tests the session route delegates access to the session entity handler.
   */
  public function testSessionRouteUsesEntityAccessRequirement(): void {
    $route = $this->container
      ->get('router.route_provider')
      ->getRouteByName('entity.ai_editorial_session.canonical');

    $this->assertSame('/admin/content/ai/{ai_editorial_session}', $route->getPath());
    $this->assertSame(
      '\Drupal\oe_ai_assistant\Controller\AiEditorialSessionController::view',
      $route->getDefault('_controller')
    );
    $this->assertSame('ai_editorial_session.view', $route->getRequirement('_entity_access'));
    $parameters = $route->getOption('parameters');
    $this->assertSame('entity:ai_editorial_session', $parameters['ai_editorial_session']['type']);
  }

  /**
   * Tests the history and activity pages check access to the session.
   */
  public function testSessionSubpagesCheckAccessToTheSession(): void {
    $permissions = [
      'use oe ai assistant',
      'view_update own sessions',
      'access content',
      'access ai editorial session neuron history',
      'access ai editorial session activity',
    ];
    $owner = $this->drupalCreateUser($permissions);
    $other_user = $this->drupalCreateUser($permissions);

    $session = $this->createSession($owner);

    $this->drupalLogin($owner);
    $this->drupalGet($session->toUrl('history'));
    $this->assertSession()->statusCodeEquals(200);
    $this->drupalGet($session->toUrl('activity'));
    $this->assertSession()->statusCodeEquals(200);

    // The other user holds the same permissions, so a 403 here can only come
    // from the _entity_access requirement on a session they don't own.
    $this->drupalLogin($other_user);
    $this->drupalGet($session->toUrl('history'));
    $this->assertSession()->statusCodeEquals(403);
    $this->drupalGet($session->toUrl('activity'));
    $this->assertSession()->statusCodeEquals(403);
  }

  /**
   * Tests creating a drafting session from the add flow.
   */
  public function testAddSessionFlow(): void {
    $user = $this->drupalCreateUser([
      'use oe ai assistant',
      'create oe_news content',
    ]);
    $this->drupalLogin($user);

    $this->drupalGet(Url::fromRoute('entity.ai_editorial_session.add_page'));
    $this->assertSession()->statusCodeEquals(200);
    $this->assertSession()->fieldExists('content_type');
    $this->assertSession()->fieldExists('label');

    // Choosing the content type scopes the mandatory template select. The first
    // submit leaves it empty, so the form redisplays with the scoped options.
    $this->submitForm([
      'content_type' => 'oe_news',
      'label' => 'my session',
      'tone' => $this->getTermIdByName('oe_ai_tone', 'Formal'),
    ], 'Save');

    // The template options now include news_default; select it and save.
    $this->submitForm([
      'template' => 'news_default',
    ], 'Save');

    $this->assertSession()->statusCodeEquals(200);
    $session = $this->container->get('entity_type.manager')
      ->getStorage('ai_editorial_session')
      ->loadByProperties(['label' => 'my session']);
    $session = reset($session);
    $this->assertNotFalse($session);
    $this->assertSame('news_default', $session->get('template')->target_id);
    $this->assertSame($session->toUrl('canonical', ['absolute' => TRUE])->toString(), $this->getUrl());
    $this->assertSessionAppPage('oe_news', (string) $session->id());
  }

  /**
   * Tests that content types without create access are not offered.
   */
  public function testAddSessionContentTypeOptionsRespectCreateAccess(): void {
    $this->container->get('entity_type.manager')
      ->getStorage('ai_drafting_template')
      ->create([
        'id' => 'contact_default',
        'label' => 'Contact (default)',
        'content_type' => 'oe_contact',
        'fields' => ['title' => ['prompt' => 'Headline.']],
      ])->save();

    $user = $this->drupalCreateUser([
      'use oe ai assistant',
      'create oe_news content',
    ]);
    $this->drupalLogin($user);

    $this->drupalGet(Url::fromRoute('entity.ai_editorial_session.add_form', [
      'ai_editorial_session_type' => 'content_creation',
    ]));

    $this->assertSession()->statusCodeEquals(200);
    $this->assertSame(['oe_news'], $this->contentTypeOptionValues());
  }

  /**
   * Tests that only content types with an enabled template are offered.
   */
  public function testAddSessionContentTypeOptionsRespectDraftingTemplates(): void {
    $user = $this->drupalCreateUser([
      'use oe ai assistant',
      'create oe_news content',
      'create oe_contact content',
    ]);
    $this->drupalLogin($user);

    $this->drupalGet(Url::fromRoute('entity.ai_editorial_session.add_form', [
      'ai_editorial_session_type' => 'content_creation',
    ]));

    $this->assertSession()->statusCodeEquals(200);
    $this->assertSame(['oe_news'], $this->contentTypeOptionValues());
  }

  /**
   * Returns the add form's content_type select option values, sorted.
   *
   * Excludes the '_none' placeholder option.
   *
   * @return string[]
   *   The option values.
   */
  private function contentTypeOptionValues(): array {
    $options = $this->getSession()->getPage()->findAll('css', 'select[name="content_type"] option');
    $values = [];
    foreach ($options as $option) {
      $value = $option->getAttribute('value');
      if ($value !== '_none') {
        $values[] = $value;
      }
    }
    sort($values);

    return $values;
  }

  /**
   * Tests the node tab no longer exposes or launches the app.
   */
  public function testNodeTabDoesNotExposeApp(): void {
    $user = $this->drupalCreateUser([
      'access content',
      'use oe ai assistant',
    ]);
    $this->drupalLogin($user);
    $node = $this->createPublishedNode('oe_news', 'Node without assistant tab');

    $this->drupalGet($node->toUrl());
    $this->assertSession()->statusCodeEquals(200);
    $this->assertSession()->linkNotExists('AI Assistant');

    $this->drupalGet('/node/' . $node->id() . '/ai-assistant');
    $this->assertSession()->statusCodeEquals(404);
    $this->assertSession()->elementNotExists('css', '#oe-ai-assistant[data-ai-app]');
  }

  /**
   * Asserts the current page contains the React app bootstrap.
   *
   * @param string $bundle
   *   The expected drafting bundle configured for the session.
   * @param string $sessionId
   *   The expected AI editorial session entity ID.
   */
  protected function assertSessionAppPage(string $bundle, string $sessionId): void {
    $session = $this->container->get('entity_type.manager')
      ->getStorage('ai_editorial_session')
      ->load($sessionId);
    // The module-provided region-less page template wraps the mount.
    $this->assertSession()->elementExists('css', '.oe-ai-session-page #oe-ai-assistant[data-ai-app]');
    $this->assertSession()->responseContains('oe_ai_assistant/js/init.js');
    $this->assertSession()->responseContains('dist/ai-editorial-assistant.iife.js');
    $this->assertSession()->responseContains('oeAiAssistant');
    $this->assertSession()->responseContains('"apiBaseUrl":"\/api\/ai"');
    $this->assertSession()->responseContains('"userId":"' . $this->loggedInUser->id() . '"');
    $this->assertSession()->responseContains('"userName":' . json_encode($this->loggedInUser->getDisplayName()));
    $this->assertSession()->responseContains('"sessionId":"' . $sessionId . '"');
    $this->assertSession()->responseContains('"sessionTitle":' . json_encode('Content creation: ' . $session->label()));
    $this->assertSession()->responseContains('"exitUrl":"\/admin\/content\/ai"');
    $this->assertSession()->responseContains('"disclaimer":"AI assistant can make mistakes. Please double-check responses."');
    $this->assertSession()->responseContains('"enabledPlugins":["drafting","echo","notes"]');
    $this->assertSession()->responseContains('"entityTypeId":"node"');
    $this->assertSession()->responseContains('"bundle":"' . $bundle . '"');
    $this->assertSession()->responseContains('"tone":{"enabled":true');
    $this->assertSession()->responseContains(json_encode([
      'id' => $this->getTermIdByName('oe_ai_tone', 'Formal'),
      'label' => 'Formal',
      'description' => 'A professional and neutral tone suitable for official or institutional communication.',
    ]));
    $this->assertSession()->responseContains('"label":"Formal"');
    $this->assertSession()->responseContains('"description":"A professional and neutral tone suitable for official or institutional communication."');
    $this->assertSession()->responseContains('"documents":{"enabled":true,"extensions":["txt","doc","docx","pdf","md"]}');
    $this->assertSession()->responseNotContains('"name":"Formal"');
    $this->assertSession()->responseNotContains('oe_ai_prompt');
  }

  /**
   * Returns the taxonomy term ID for a fixture term.
   */
  protected function getTermIdByName(string $vid, string $name): string {
    $terms = $this->container
      ->get('entity_type.manager')
      ->getStorage('taxonomy_term')
      ->loadByProperties([
        'vid' => $vid,
        'name' => $name,
      ]);

    $term = reset($terms);
    if (!$term) {
      $this->fail(sprintf('Term "%s" was not found in "%s".', $name, $vid));
    }

    return (string) $term->id();
  }

  /**
   * Deletes all editorial context terms from the test site.
   */
  protected function deleteEditorialContextTerms(): void {
    $storage = $this->container
      ->get('entity_type.manager')
      ->getStorage('taxonomy_term');
    $ids = $storage->getQuery()
      ->accessCheck(FALSE)
      ->condition('vid', 'oe_ai_tone')
      ->execute();

    if ($ids) {
      $storage->delete($storage->loadMultiple($ids));
    }
  }

}
