<?php

declare(strict_types=1);

namespace Drupal\Tests\oe_ai_assistant\Kernel;

use Drupal\language\Entity\ConfigurableLanguage;
use Drupal\node\Entity\Node;
use Drupal\oe_ai_assistant\Exception\ActionException;
use Drupal\oe_ai_assistant\Plugin\AiAssistantPluginManager;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Component\HttpFoundation\Request;

/**
 * Kernel tests for AI editorial session access control.
 */
#[Group('oe_ai_assistant')]
class AiEditorialSessionAccessTest extends AiEditorialSessionKernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['language', 'content_translation'];

  /**
   * Tests create access follows target content type permissions.
   */
  public function testCreateAccess(): void {
    $access_handler = $this->container->get('entity_type.manager')
      ->getAccessControlHandler('ai_editorial_session');

    $author = $this->createUser(['use oe ai assistant', 'create oe_news content']);
    $gateless_author = $this->createUser(['create oe_news content']);
    $viewer = $this->createUser();
    $admin = $this->createUser(['administer ai editorial sessions']);

    $this->assertTrue($access_handler->createAccess('drafting', $author, ['content_type' => 'oe_news']));
    $this->assertFalse($access_handler->createAccess('drafting', $author, ['content_type' => 'oe_contact']));
    $this->assertTrue($access_handler->createAccess('drafting', $author));
    $this->assertFalse($access_handler->createAccess('drafting', $viewer, ['content_type' => 'oe_news']));
    $this->assertTrue($access_handler->createAccess('drafting', $admin, ['content_type' => 'oe_news']));

    // The content type create permission is not enough on its own: without
    // 'use oe ai assistant' the session would be orphaned at birth.
    $this->assertFalse($access_handler->createAccess('drafting', $gateless_author, ['content_type' => 'oe_news']));
    $this->assertFalse($access_handler->createAccess('drafting', $gateless_author));
  }

  /**
   * Tests owners, collaborators, and admins get expected entity access.
   */
  public function testEntityAccess(): void {
    $owner = $this->createUser([
      'use oe ai assistant',
      'access content',
      'create oe_news content',
      'edit own oe_news content',
    ]);
    $collaborator = $this->createUser(['use oe ai assistant', 'access content', 'edit any oe_news content']);
    $viewer = $this->createUser(['access content']);
    $admin = $this->createUser(['administer ai editorial sessions']);

    $node = $this->createPublishedNode('oe_news', 'Shared node');
    $node->setOwnerId((int) $owner->id())->save();

    $private_session = $this->createSession($owner);
    $shared_session = $this->createSession($owner, $node);

    // With no node yet, the content_type create permission is the tier that
    // decides, not ownership (testPreSaveFallbackUsesContentTypePermission
    // has the full matrix). The owner passes because they hold it.
    $this->assertTrue($private_session->access('view', $owner));
    $this->assertTrue($private_session->access('update', $owner));
    $this->assertFalse($private_session->access('view', $viewer));
    $this->assertFalse($private_session->access('update', $viewer));

    // Once the session has a node, anyone who can edit that node can work on
    // it, owner or not, as long as they also hold 'use oe ai assistant'.
    // $viewer has node view access through 'access content' but not that
    // permission, so it stays forbidden.
    $this->assertFalse($shared_session->access('view', $viewer));
    $this->assertFalse($shared_session->access('update', $viewer));
    $this->assertTrue($shared_session->access('view', $collaborator));
    $this->assertTrue($shared_session->access('update', $collaborator));
    $this->assertTrue($shared_session->access('view', $owner));
    $this->assertTrue($shared_session->access('update', $owner));

    // The create-permission tier only applies while there is no node (see
    // testContentTypeFallbackOnlyAppliesBeforePublication). $node exists
    // here, so 'create oe_news content' without real node access is denied.
    $fallbackCollaborator = $this->createUser(['use oe ai assistant', 'create oe_news content']);
    $this->assertFalse($shared_session->access('view', $fallbackCollaborator));
    $this->assertFalse($shared_session->access('update', $fallbackCollaborator));

    $this->assertTrue($shared_session->access('view', $admin));
    $this->assertTrue($shared_session->access('update', $admin));
    $this->assertTrue($shared_session->access('delete', $admin));
    $this->assertFalse($shared_session->access('delete', $owner));
  }

  /**
   * Tests node, content type and ownership access alone are not enough.
   *
   * 'use oe ai assistant' gates the whole feature, so none of the
   * collaboration tiers may get round it.
   */
  public function testUseAiAssistantPermissionIsRequired(): void {
    $node_collaborator = $this->createUser(['access content', 'edit any oe_news content']);
    $content_type_collaborator = $this->createUser(['create oe_news content']);
    $owner_without_permission = $this->createUser(['create oe_news content']);
    $admin = $this->createUser(['administer ai editorial sessions']);

    $node_owner = $this->createUser(['use oe ai assistant', 'create oe_news content']);
    $node = $this->createPublishedNode('oe_news', 'Gated node');
    $shared_session = $this->createSession($node_owner, $node);
    $owned_session = $this->createSession($owner_without_permission);

    // Neither node access nor the content type create permission grants
    // session access without 'use oe ai assistant', though each of them
    // passes in testEntityAccess() when paired with it.
    $this->assertFalse($shared_session->access('view', $node_collaborator));
    $this->assertFalse($shared_session->access('update', $node_collaborator));
    $this->assertFalse($shared_session->access('view', $content_type_collaborator));
    $this->assertFalse($shared_session->access('update', $content_type_collaborator));

    // Ownership is not a bypass either.
    $this->assertFalse($owned_session->access('view', $owner_without_permission));
    $this->assertFalse($owned_session->access('update', $owner_without_permission));

    // 'administer ai editorial sessions' still gets through the gate.
    $this->assertTrue($shared_session->access('view', $admin));
    $this->assertTrue($shared_session->access('update', $admin));
  }

  /**
   * Tests the content_type fallback only applies while there is no node.
   */
  public function testContentTypeFallbackOnlyAppliesBeforePublication(): void {
    $creator = $this->createUser(['use oe ai assistant', 'create oe_news content']);
    $fallbackCollaborator = $this->createUser(['use oe ai assistant', 'create oe_news content']);

    $nodeless_session = $this->createSession($creator);

    $deleted_node = $this->createPublishedNode('oe_news', 'Deleted node');
    $deleted_node_session = $this->createSession($creator, $deleted_node);
    $deleted_node->delete();

    $unpublished_node = Node::create(['type' => 'oe_news', 'title' => 'Draft node', 'status' => 0]);
    $unpublished_node->save();
    $unpublished_session = $this->createSession($creator, $unpublished_node);

    $published_node = $this->createPublishedNode('oe_news', 'Published node');
    $published_session = $this->createSession($creator, $published_node);

    // No node at all and a reference to a deleted node both read as
    // getNode() === NULL, so the content_type permission still counts.
    $this->assertNull($nodeless_session->getNode());
    $this->assertTrue($nodeless_session->access('view', $fallbackCollaborator));
    $this->assertTrue($nodeless_session->access('update', $fallbackCollaborator));

    $this->assertNull($deleted_node_session->getNode());
    $this->assertTrue($deleted_node_session->access('view', $fallbackCollaborator));
    $this->assertTrue($deleted_node_session->access('update', $fallbackCollaborator));

    // Once a node exists, even an unpublished one, the content_type
    // permission is no longer enough: it takes real node access or
    // ownership. This is what stops a bundle-wide create permission from
    // reading or resetting another editor's session.
    $this->assertFalse($unpublished_session->access('view', $fallbackCollaborator));
    $this->assertFalse($unpublished_session->access('update', $fallbackCollaborator));

    $this->assertFalse($published_session->access('view', $fallbackCollaborator));
    $this->assertFalse($published_session->access('update', $fallbackCollaborator));

    // Entity queries mirror the same restriction.
    $this->container->get('current_user')->setAccount($fallbackCollaborator);
    $ids = $this->container->get('entity_type.manager')
      ->getStorage('ai_editorial_session')
      ->getQuery()
      ->accessCheck(TRUE)
      ->execute();
    $this->assertArrayHasKey($nodeless_session->id(), $ids);
    $this->assertArrayHasKey($deleted_node_session->id(), $ids);
    $this->assertArrayNotHasKey($unpublished_session->id(), $ids);
    $this->assertArrayNotHasKey($published_session->id(), $ids);
  }

  /**
   * Tests the pre-save fallback delegates to the content_type permission.
   */
  public function testPreSaveFallbackUsesContentTypePermission(): void {
    $creator = $this->createUser(['use oe ai assistant', 'create oe_news content']);
    $colleague = $this->createUser(['use oe ai assistant', 'create oe_news content']);
    $outsider = $this->createUser(['access content']);

    $session = $this->createSession($creator);

    $this->assertNull($session->getNode());
    $this->assertTrue($session->access('view', $creator));
    $this->assertTrue($session->access('update', $creator));
    // Any account holding the target bundle's create permission
    // collaborates pre-save too, not just the creator.
    $this->assertTrue($session->access('view', $colleague));
    $this->assertTrue($session->access('update', $colleague));
    $this->assertFalse($session->access('view', $outsider));
    $this->assertFalse($session->access('update', $outsider));
  }

  /**
   * Tests the last-resort owner fallback when content_type is also unset.
   */
  public function testPreSaveFallbackWithoutContentTypeFallsBackToOwner(): void {
    $owner = $this->createUser(['use oe ai assistant', 'create oe_news content']);
    $other = $this->createUser(['use oe ai assistant', 'create oe_news content']);

    /** @var \Drupal\oe_ai_assistant\Entity\AiEditorialSessionInterface $session */
    $session = $this->container->get('entity_type.manager')
      ->getStorage('ai_editorial_session')
      ->create([
        'type' => 'content_creation',
        'uid' => $owner->id(),
      ]);
    $session->save();

    $this->assertSame('', $session->getContentType());
    $this->assertTrue($session->access('view', $owner));
    $this->assertTrue($session->access('update', $owner));
    $this->assertFalse($session->access('view', $other));
    $this->assertFalse($session->access('update', $other));
  }

  /**
   * Tests access-checked entity queries only return visible sessions.
   */
  public function testEntityQueryFiltering(): void {
    $owner = $this->createUser();
    $editor = $this->createUser(['use oe ai assistant', 'access content', 'edit any oe_news content']);
    $viewOnly = $this->createUser(['use oe ai assistant', 'access content']);

    $visible_node = $this->createPublishedNode('oe_news', 'Visible node');

    $own_session = $this->createSession($editor);
    $shared_session = $this->createSession($owner, $visible_node);
    $private_session = $this->createSession($owner);

    $this->container->get('current_user')->setAccount($editor);

    $ids = $this->container->get('entity_type.manager')
      ->getStorage('ai_editorial_session')
      ->getQuery()
      ->accessCheck(TRUE)
      ->sort('id')
      ->execute();

    $this->assertArrayHasKey($own_session->id(), $ids);
    // Collaboration via node access: $editor does not own this session, but
    // can edit the node attached to it.
    $this->assertArrayHasKey($shared_session->id(), $ids);
    $this->assertArrayNotHasKey($private_session->id(), $ids);

    // Node view access is not enough, the same as at the entity level, where
    // the check asks for node update.
    $this->container->get('current_user')->setAccount($viewOnly);
    $view_only_ids = $this->container->get('entity_type.manager')
      ->getStorage('ai_editorial_session')
      ->getQuery()
      ->accessCheck(TRUE)
      ->execute();
    $this->assertArrayNotHasKey($shared_session->id(), $view_only_ids);
  }

  /**
   * Tests query filtering against real node access grants.
   */
  public function testEntityQueryFilteringRespectsNodeAccessGrants(): void {
    $this->enableModules(['node_access_test']);

    $creator = $this->createUser(['use oe ai assistant']);
    // node_access_test grants the node owner update automatically, with no
    // 'edit own/any' permission at all.
    $nodeOwner = $this->createUser(['use oe ai assistant', 'access content']);
    // node_access_test grants 'node test view' holders view only.
    $viewGrantee = $this->createUser(['use oe ai assistant', 'access content', 'node test view']);

    $node = $this->createPublishedNode('oe_news', 'Grant-governed node');
    $node->setOwnerId((int) $nodeOwner->id())->save();

    $session = $this->createSession($creator, $node);

    $this->container->get('current_user')->setAccount($nodeOwner);
    $owner_ids = $this->container->get('entity_type.manager')
      ->getStorage('ai_editorial_session')
      ->getQuery()
      ->accessCheck(TRUE)
      ->execute();
    $this->assertArrayHasKey($session->id(), $owner_ids);

    $this->container->get('current_user')->setAccount($viewGrantee);
    $view_grantee_ids = $this->container->get('entity_type.manager')
      ->getStorage('ai_editorial_session')
      ->getQuery()
      ->accessCheck(TRUE)
      ->execute();
    $this->assertArrayNotHasKey($session->id(), $view_grantee_ids);
  }

  /**
   * Tests query filtering respects 'edit own' against the real node owner.
   */
  public function testEntityQueryFilteringRespectsEditOwnPermission(): void {
    $creator = $this->createUser(['use oe ai assistant']);
    $nodeOwner = $this->createUser(['use oe ai assistant', 'access content', 'edit own oe_news content']);
    $otherEditor = $this->createUser(['use oe ai assistant', 'access content', 'edit own oe_news content']);

    $node = $this->createPublishedNode('oe_news', 'Owned node');
    $node->setOwnerId((int) $nodeOwner->id())->save();

    $session = $this->createSession($creator, $node);

    $this->container->get('current_user')->setAccount($nodeOwner);
    $owner_ids = $this->container->get('entity_type.manager')
      ->getStorage('ai_editorial_session')
      ->getQuery()
      ->accessCheck(TRUE)
      ->execute();
    $this->assertArrayHasKey($session->id(), $owner_ids);

    // Holding the same 'edit own' permission is not enough without owning
    // the node it is attached to.
    $this->container->get('current_user')->setAccount($otherEditor);
    $other_ids = $this->container->get('entity_type.manager')
      ->getStorage('ai_editorial_session')
      ->getQuery()
      ->accessCheck(TRUE)
      ->execute();
    $this->assertArrayNotHasKey($session->id(), $other_ids);
  }

  /**
   * Tests 'bypass node access' grants session access on its own.
   */
  public function testEntityQueryFilteringRespectsBypassNodeAccess(): void {
    $creator = $this->createUser(['use oe ai assistant']);
    $node = $this->createPublishedNode('oe_news', 'Bypassed node');
    $session = $this->createSession($creator, $node);

    $bypasser = $this->createUser(['use oe ai assistant', 'bypass node access']);
    $this->container->get('current_user')->setAccount($bypasser);

    $ids = $this->container->get('entity_type.manager')
      ->getStorage('ai_editorial_session')
      ->getQuery()
      ->accessCheck(TRUE)
      ->execute();
    $this->assertArrayHasKey($session->id(), $ids);
  }

  /**
   * Tests a node with translations does not inflate the session count.
   */
  public function testEntityQueryFilteringDoesNotDuplicateTranslatedNodes(): void {
    ConfigurableLanguage::createFromLangcode('fr')->save();
    \Drupal::service('content_translation.manager')->setEnabled('node', 'oe_news', TRUE);

    // 'create oe_news content' is what pulls in the content_type_node_data
    // join, and that join is where a translated node could duplicate rows.
    // Without the permission there is no join and nothing to de-duplicate.
    $editor = $this->createUser([
      'use oe ai assistant',
      'access content',
      'create oe_news content',
      'edit any oe_news content',
    ]);
    $node = $this->createPublishedNode('oe_news', 'Translatable node');
    $node->addTranslation('fr', ['title' => 'Nœud traduit'])->save();

    $this->createSession($editor, $node);

    $this->container->get('current_user')->setAccount($editor);
    $count = (int) $this->container->get('entity_type.manager')
      ->getStorage('ai_editorial_session')
      ->getQuery()
      ->accessCheck(TRUE)
      ->count()
      ->execute();

    $this->assertSame(1, $count);
  }

  /**
   * Tests chat, reset and document actions deny a view-only collaborator.
   *
   * $viewOnly can see the attached node but not edit it, so it fails both
   * access('view') and access('update'): checkSessionAccess() asks for node
   * update either way. That is why 'list-documents', which only needs
   * session 'view', is refused along with the rest.
   */
  #[DataProvider('viewOnlySessionActionProvider')]
  public function testViewOnlyUserDeniedOnSessionActions(string $action): void {
    $owner = $this->createUser(['use oe ai assistant', 'create oe_news content']);
    $node = $this->createPublishedNode('oe_news', 'View-only gated node');
    $session = $this->createSession($owner, $node);

    $viewOnly = $this->createUser(['use oe ai assistant', 'access content']);
    $this->container->get('current_user')->setAccount($viewOnly);

    $plugin = $this->container->get(AiAssistantPluginManager::class)
      ->createInstance('drafting');

    try {
      $plugin->executeAction($action, $this->createSessionActionRequest($action, (string) $session->id()));
      $this->fail(sprintf('The %s action did not deny access.', $action));
    }
    catch (ActionException $e) {
      $this->assertSame('forbidden', $e->errorCode);
      $this->assertSame(403, $e->statusCode);
    }
  }

  /**
   * The actions a view-only collaborator must be refused.
   *
   * @return array<string, array{0: string}>
   *   The action name, keyed and wrapped for the data provider.
   */
  public static function viewOnlySessionActionProvider(): array {
    return [
      'chat' => ['chat'],
      'reset' => ['reset'],
      'add-document' => ['add-document'],
      'list-documents' => ['list-documents'],
      'remove-document' => ['remove-document'],
      'extract-document' => ['extract-document'],
    ];
  }

  /**
   * Builds the request each action needs to reach its own access check.
   *
   * Both resolveDocumentRepository() and extractUserMessage() run before
   * loadSession(), so the body has to satisfy them first. Otherwise the
   * action throws a 400 before we get to the 403 this test is after.
   */
  private function createSessionActionRequest(string $action, string $sessionId): Request {
    if ($action === 'add-document') {
      $query = http_build_query(['sessionId' => $sessionId, 'category' => 'context', 'filename' => 'denied.txt']);
      return Request::create('?' . $query, 'POST', [], [], [], ['CONTENT_TYPE' => 'application/octet-stream'], 'contents');
    }

    $body = ['sessionId' => $sessionId, 'category' => 'context'];
    if ($action === 'chat') {
      $body['message'] = 'Hello';
    }
    if ($action === 'remove-document' || $action === 'extract-document') {
      $body['documentId'] = '1';
    }

    return Request::create('', 'POST', [], [], [], ['CONTENT_TYPE' => 'application/json'], json_encode($body, JSON_THROW_ON_ERROR));
  }

}
