<?php

/**
 * Regression: being allowed to use the editor must not give read access to any post.
 *
 * A contributor could ask the placeholder and search endpoints to render or list content they can not read:
 * private, draft and password protected posts of other users, any post meta (WP_Post::__get() reads the meta
 * for an unknown property) and the posts of non public post types.
 */
class EditorApiContentDisclosureCest
{
    private $ids = [];
    private $contributorId;

    public function _before(FunctionalTester $I)
    {
        wp_cache_flush();

        $this->contributorId = $I->haveUserInDatabase('contrib', 'contributor', ['user_pass' => 'contrib']);

        $victim = ['post_type' => 'post', 'post_author' => 1];

        $this->ids['private'] = $I->havePostInDatabase($victim + ['post_status' => 'private', 'post_title' => 'TITLE_PRIVATE', 'post_content' => 'SECRET_PRIVATE']);
        $this->ids['draft']   = $I->havePostInDatabase($victim + ['post_status' => 'draft', 'post_title' => 'TITLE_DRAFT', 'post_content' => 'SECRET_DRAFT']);
        $this->ids['pass']    = $I->havePostInDatabase($victim + ['post_status' => 'publish', 'post_title' => 'TITLE_PASS', 'post_content' => 'SECRET_PASS', 'post_password' => 'SECRET_PW']);
        $this->ids['public']  = $I->havePostInDatabase($victim + ['post_status' => 'publish', 'post_title' => 'TITLE_PUBLIC', 'post_name' => 'public-slug', 'meta_input' => ['secret_meta' => 'SECRET_META']]);
        $this->ids['own']     = $I->havePostInDatabase(['post_type' => 'post', 'post_status' => 'draft', 'post_title' => 'TITLE_OWN', 'post_author' => $this->contributorId]);

        $I->loginAs('contrib', 'contrib');
        wp_set_current_user($this->contributorId);
    }

    private function url($action)
    {
        return 'wp-admin/admin-ajax.php?' . build_query([
                'action'  => Brizy_Editor::prefix($action),
                'hash'    => wp_create_nonce(Brizy_Editor_API::nonce),
                'version' => BRIZY_EDITOR_VERSION,
            ]);
    }

    private function renderPlaceholder(FunctionalTester $I, $postId, $placeholder)
    {
        $I->sendAjaxPostRequest($this->url(Brizy_Editor_API::AJAX_PLACEHOLDER_CONTENT), [
            'post_id'      => $postId,
            'placeholders' => [$placeholder],
        ]);
    }

    public function unreadablePosts()
    {
        return [['post' => 'private'], ['post' => 'draft']];
    }

    /**
     * @dataProvider unreadablePosts
     */
    public function contributorCannotRenderPlaceholdersForUnreadablePost(FunctionalTester $I, \Codeception\Example $example)
    {
        $this->renderPlaceholder($I, $this->ids[$example['post']], "{{editor_post_field property='post_content'}}");
        $I->seeResponseCodeIs(403);
        $I->dontSeeResponseContains('SECRET_');
    }

    /**
     * @dataProvider unreadablePosts
     */
    public function contributorCannotRenderBulkPlaceholdersForUnreadablePost(FunctionalTester $I, \Codeception\Example $example)
    {
        $I->sendAjaxPostRequest($this->url(Brizy_Editor_API::AJAX_PLACEHOLDERS_CONTENT), [
            'p' => [
                $this->ids['own']             => ["{{editor_post_field property='post_title'}}"],
                $this->ids[$example['post']] => ["{{editor_post_field property='post_content'}}"],
            ],
        ]);
        $I->seeResponseCodeIs(403);
        $I->dontSeeResponseContains('SECRET_');
    }

    public function postFieldDoesNotExposeMetaOrPassword(FunctionalTester $I)
    {
        $this->renderPlaceholder($I, $this->ids['public'], "{{editor_post_field property='secret_meta'}}");
        $I->seeResponseCodeIs(200);
        $I->dontSeeResponseContains('SECRET_META');

        foreach (['post_password', 'post_content', 'post_excerpt'] as $property) {
            $this->renderPlaceholder($I, $this->ids['pass'], "{{editor_post_field property='$property'}}");
            $I->seeResponseCodeIs(200);
            $I->dontSeeResponseContains('SECRET_');
        }
    }

    public function postFieldStillWorksForReadablePosts(FunctionalTester $I)
    {
        $this->renderPlaceholder($I, $this->ids['own'], "{{editor_post_field property='post_title'}}");
        $I->seeResponseCodeIs(200);
        $I->seeResponseContains('TITLE_OWN');

        $this->renderPlaceholder($I, $this->ids['public'], "{{editor_post_field property='post_name'}}");
        $I->seeResponseCodeIs(200);
        $I->seeResponseContains('public-slug');
    }

    public function postsPlaceholderIgnoresTheQueryArgumentsThatExposeContent(FunctionalTester $I)
    {
        $this->renderPlaceholder($I, $this->ids['own'], "{{editor_posts post_status='any' suppress_filters='1' posts_per_page='-1'}}");
        $I->seeResponseCodeIs(200);
        $I->seeResponseContains('TITLE_PUBLIC');
        $I->seeResponseContains('TITLE_PASS');
        $I->dontSeeResponseContains('TITLE_PRIVATE');
        $I->dontSeeResponseContains('TITLE_DRAFT');
        $I->dontSeeResponseContains('SECRET_');
    }

    public function postListContainsOnlyReadablePosts(FunctionalTester $I)
    {
        $I->sendAjaxPostRequest($this->url(Brizy_Editor_API::AJAX_GET_POST_OBJECTS), ['postType' => 'post']);
        $I->seeResponseCodeIs(200);
        $I->seeResponseContains('TITLE_PUBLIC');
        $I->seeResponseContains('TITLE_OWN');
        $I->dontSeeResponseContains('TITLE_PRIVATE');
        $I->dontSeeResponseContains('TITLE_DRAFT');
    }

    public function nonPublicPostTypesAreNotListedOrReadable(FunctionalTester $I)
    {
        // Same shape as the WooCommerce coupons: not public, with its own capabilities.
        register_post_type('secret_type', ['public' => false, 'capability_type' => 'secret', 'map_meta_cap' => true]);
        $secretId = $I->havePostInDatabase(['post_type' => 'secret_type', 'post_status' => 'publish', 'post_author' => 1]);

        $I->assertFalse(Brizy_Editor_User::can_list_post_type('secret_type'));
        $I->assertFalse(Brizy_Editor_User::can_list_post_type('missing_type'));
        $I->assertFalse(Brizy_Editor_User::can_list_post_type(['post']));
        $I->assertTrue(Brizy_Editor_User::can_list_post_type('post'));

        $I->assertFalse(Brizy_Editor_User::can_read_post($secretId), 'read_post is granted for any published post');
        $I->assertFalse(Brizy_Editor_User::can_read_post($this->ids['private']));
        $I->assertFalse(Brizy_Editor_User::can_read_post($this->ids['draft']));
        $I->assertFalse(Brizy_Editor_User::can_read_post(0));
        $I->assertTrue(Brizy_Editor_User::can_read_post($this->ids['public']));
        $I->assertTrue(Brizy_Editor_User::can_read_post($this->ids['own']));

        wp_set_current_user(0);
        $I->assertTrue(Brizy_Editor_User::can_read_post($this->ids['public']), 'Visitors read the public posts');
        $I->assertFalse(Brizy_Editor_User::can_read_post($this->ids['private']));

        unregister_post_type('secret_type');
    }

    public function onlyPublishedLayoutEntitiesAreReadable(FunctionalTester $I)
    {
        $draft     = $I->havePostInDatabase(['post_type' => Brizy_Admin_Blocks_Main::CP_GLOBAL, 'post_status' => 'draft', 'post_author' => 1]);
        $published = $I->havePostInDatabase(['post_type' => Brizy_Admin_Blocks_Main::CP_GLOBAL, 'post_status' => 'publish', 'post_author' => 1]);
        $saved     = $I->havePostInDatabase(['post_type' => Brizy_Admin_Blocks_Main::CP_SAVED, 'post_status' => 'publish', 'post_author' => 1]);

        $I->assertFalse(Brizy_Editor_User::can_read_post($draft));
        $I->assertFalse(Brizy_Editor_User::can_read_post($saved), 'The saved blocks are never rendered for visitors');
        $I->assertTrue(Brizy_Editor_User::can_read_post($published));
    }

    /**
     * A denied entity must not fall back to the post of the context.
     */
    public function deniedEntityRendersNothing(FunctionalTester $I)
    {
        $placeholder = new Brizy_Content_Placeholders_Simple('', 'test', function ($context, $placeholder, $entity) {
            return $entity ? 'ENTITY' : 'CONTEXT';
        });
        $context = Brizy_Content_ContextFactory::createContext(Brizy_Editor_Project::get(), get_post($this->ids['own']));
        $value   = function ($entityId) use ($placeholder, $context) {
            return $placeholder->getValue($context, new \BrizyPlaceholders\ContentPlaceholder('test', '{{test}}', ['entityType' => 'post', 'entityId' => $entityId]));
        };

        $I->assertSame('', $value($this->ids['private']));
        $I->assertSame('ENTITY', $value($this->ids['public']));
        $I->assertSame('CONTEXT', $value(99999999), 'A missing post keeps the fallback to the context');
    }

    public function postsPlaceholderListsAttachmentsAndOrdersByMeta(FunctionalTester $I)
    {
        $I->havePostInDatabase(['post_type' => 'attachment', 'post_status' => 'inherit', 'post_title' => 'TITLE_ATTACHMENT', 'post_author' => 1]);
        $this->renderPlaceholder($I, $this->ids['own'], "{{editor_posts post_type='attachment' posts_per_page='-1'}}");
        $I->seeResponseCodeIs(200);
        $I->seeResponseContains('TITLE_ATTACHMENT');

        $this->renderPlaceholder($I, $this->ids['own'], "{{editor_posts meta_key='secret_meta' meta_value='SECRET_META' orderby='meta_value' posts_per_page='-1'}}");
        $I->seeResponseCodeIs(200);
        $I->seeResponseContains('TITLE_PUBLIC');
        $I->dontSeeResponseContains('SECRET_');
    }

    public function searchIgnoresNonPublicPostTypes(FunctionalTester $I)
    {
        $I->sendAjaxPostRequest($this->url(Brizy_Editor_API::AJAX_SEARCH_POST), ['post_type' => 'nav_menu_item', 'search' => 'a']);
        $I->seeResponseCodeIs(200);
        $I->seeResponseContains('"data":[]');

        $I->sendAjaxPostRequest($this->url(Brizy_Editor_API::AJAX_SEARCH_POST), ['post_type' => 'post', 'search' => 'TITLE_PUBLIC']);
        $I->seeResponseCodeIs(200);
        $I->seeResponseContains('TITLE_PUBLIC');
    }
}
