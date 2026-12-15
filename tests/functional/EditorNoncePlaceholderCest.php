<?php

/**
 * The nonce is created for the user that views the page, while the placeholder is written by the author of the
 * content. The author must never be able to choose the action the nonce is valid for.
 */
class EditorNoncePlaceholderCest {

	private $userId;

	public function _before( FunctionalTester $I ) {
		$this->userId = get_current_user_id();

		$admins = get_users( [ 'role' => 'administrator', 'number' => 1, 'fields' => 'ID' ] );
		wp_set_current_user( (int) $admins[0] );
	}

	public function _after( FunctionalTester $I ) {
		wp_set_current_user( $this->userId );
	}

	private function compile( $attributes ) {
		return apply_filters( 'brizy_content', "{{editor_nonce $attributes}}", Brizy_Editor_Project::get(), null );
	}

	public function arbitraryActionIsNotSignedTest( FunctionalTester $I ) {
		foreach ( [ 'bulk-users', 'wp_rest', 'brizy-admin-nonce', Brizy_Editor_Forms_Api::SUBMIT_NONCE ] as $action ) {
			$I->assertSame( '', $this->compile( "action='$action'" ), "No nonce must be created for '$action'" );
		}
	}

	public function missingActionIsNotSignedTest( FunctionalTester $I ) {
		$I->assertSame( '', $this->compile( '' ) );
	}

	public function editorApiActionIsScopedToFormSubmitTest( FunctionalTester $I ) {
		$nonce = $this->compile( "showfor='authenticated_user' action='" . Brizy_Editor_API::nonce . "'" );

		$I->assertNotEmpty( $nonce );
		$I->assertNotFalse( wp_verify_nonce( $nonce, Brizy_Editor_Forms_Api::SUBMIT_NONCE ), 'The nonce must be accepted by the form submit' );
		$I->assertFalse( wp_verify_nonce( $nonce, Brizy_Editor_API::nonce ), 'The nonce must not be accepted by the editor api' );
	}

	public function loginActionIsKeptTest( FunctionalTester $I ) {
		$nonce = $this->compile( "action='brizy-login'" );

		$I->assertNotEmpty( $nonce );
		$I->assertNotFalse( wp_verify_nonce( $nonce, 'brizy-login' ) );
	}

	public function showForAuthenticatedUserIsEmptyForVisitorTest( FunctionalTester $I ) {
		wp_set_current_user( 0 );

		$I->assertSame( '', $this->compile( "showfor='authenticated_user' action='" . Brizy_Editor_API::nonce . "'" ) );
	}
}
