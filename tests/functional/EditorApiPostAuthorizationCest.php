<?php

/**
 * Regression: the editor API must authorize the post it actually operates on.
 *
 * Brizy_Editor::currentPostId() resolves the target from `brizy_post` before `post`, while the
 * generic check only authorized `post`. A contributor could pass `post` = own draft (or omit it)
 * and `brizy_post` = someone else's published page.
 */
class EditorApiPostAuthorizationCest
{
    private $victimPageId;
    private $ownDraftId;
    private $contributorId;

    public function _before(FunctionalTester $I)
    {
        wp_cache_flush();

        $this->contributorId = $I->haveUserInDatabase('contrib', 'contributor', ['user_pass' => 'contrib']);

        $this->victimPageId = $I->havePostInDatabase([
            'post_type'   => 'page',
            'post_status' => 'publish',
            'post_author' => 1,
            'meta_input'  => [
                Brizy_Editor_Constants::BRIZY_ENABLED       => 1,
                '_thumbnail_id'                             => 999,
                '_wp_page_template'                         => 'default',
                Brizy_Editor_Post::BRIZY_POST_COMPILED_SECTIONS => base64_encode('{"original":true}'),
            ],
        ]);

        $this->ownDraftId = $I->havePostInDatabase([
            'post_type'   => 'post',
            'post_status' => 'draft',
            'post_author' => $this->contributorId,
            'meta_input'  => [Brizy_Editor_Constants::BRIZY_ENABLED => 1],
        ]);

        $I->loginAs('contrib', 'contrib');
        wp_set_current_user($this->contributorId);
    }

    private function url($action, array $params)
    {
        return 'wp-admin/admin-ajax.php?' . build_query(array_merge([
                'action'  => Brizy_Editor::prefix($action),
                'hash'    => wp_create_nonce(Brizy_Editor_API::nonce),
                'version' => BRIZY_EDITOR_VERSION,
            ], $params));
    }

    public function targetParamVariants()
    {
        return [
            ['name' => 'own post in `post`, victim in brizy_post', 'withOwnPost' => true],
            ['name' => '`post` omitted, victim in brizy_post', 'withOwnPost' => false],
        ];
    }

    private function targetParams(\Codeception\Example $example)
    {
        $params = [Brizy_Editor::prefix('_post') => $this->victimPageId];
        if ($example['withOwnPost']) {
            $params['post'] = $this->ownDraftId;
        }

        return $params;
    }

    /**
     * @dataProvider targetParamVariants
     */
    public function contributorCannotRemoveOthersFeaturedImage(FunctionalTester $I, \Codeception\Example $example)
    {
        $I->sendAjaxPostRequest($this->url(Brizy_Editor_API::AJAX_REMOVE_FEATURED_IMAGE, $this->targetParams($example)));
        $I->seeResponseCodeIs(403);
        $I->seePostMetaInDatabase(['post_id' => $this->victimPageId, 'meta_key' => '_thumbnail_id', 'meta_value' => 999]);
    }

    /**
     * @dataProvider targetParamVariants
     */
    public function contributorCannotSetOthersFeaturedImageFocalPoint(FunctionalTester $I, \Codeception\Example $example)
    {
        $I->sendAjaxPostRequest($this->url(Brizy_Editor_API::AJAX_SET_IMAGE_FOCAL_PT, $this->targetParams($example) + [
                'attachmentId' => 999,
                'pointX'       => 1,
                'pointY'       => 1,
            ]));
        $I->seeResponseCodeIs(403);
        $I->dontSeePostMetaInDatabase(['post_id' => $this->victimPageId, 'meta_key' => 'brizy_attachment_focal_point']);
    }

    /**
     * @dataProvider targetParamVariants
     */
    public function contributorCannotOverwriteOthersPage(FunctionalTester $I, \Codeception\Example $example)
    {
        $I->sendAjaxPostRequest($this->url(Brizy_Editor_API::AJAX_UPDATE, $this->targetParams($example)), [
            'status'      => 'publish',
            'template'    => 'attacker-template.php',
            'compiled'    => '{}',
            'data'        => '{}',
            'dataVersion' => 1,
            'is_autosave' => 0,
        ]);
        $I->seeResponseCodeIs(403);
        $I->seePostMetaInDatabase(['post_id' => $this->victimPageId, 'meta_key' => '_wp_page_template', 'meta_value' => 'default']);
        $I->seePostMetaInDatabase([
            'post_id'    => $this->victimPageId,
            'meta_key'   => Brizy_Editor_Post::BRIZY_POST_COMPILED_SECTIONS,
            'meta_value' => base64_encode('{"original":true}'),
        ]);
    }

    public function contributorCanStillRemoveOwnFeaturedImage(FunctionalTester $I)
    {
        $I->havePostmetaInDatabase($this->ownDraftId, '_thumbnail_id', 999);
        $I->sendAjaxPostRequest($this->url(Brizy_Editor_API::AJAX_REMOVE_FEATURED_IMAGE, ['post' => $this->ownDraftId]));
        $I->seeResponseCodeIsSuccessful();
        $I->dontSeePostMetaInDatabase(['post_id' => $this->ownDraftId, 'meta_key' => '_thumbnail_id']);
    }
}
