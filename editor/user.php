<?php if ( ! defined( 'ABSPATH' ) ) {
	die( 'Direct access forbidden.' );
}

class Brizy_Editor_User {

	private static $is_allowed_for_current_user;

	private static $instance;

	/**
	 * @var Brizy_Editor_API_AccessToken
	 */
	private $token;

	/**
	 * @var Brizy_Editor_Storage_Common
	 */
	private $common_storage;

	/**
	 * @var string
	 */
	private $platform_user_id;

	/**
	 * @var string
	 */
	private $platform_user_email;

	/**
	 * @var string
	 */
	private $platform_user_signature;

	/**
	 * Brizy_Editor_User constructor.
	 *
	 * @param $common_storage
	 *
	 * @throws Brizy_Editor_Exceptions_NotFound
	 */
	protected function __construct( $common_storage ) {

		$this->common_storage = $common_storage;

		$this->platform_user_id        = $common_storage->get( 'platform_user_id' );
		$this->platform_user_email     = $common_storage->get( 'platform_user_email' );
		$this->platform_user_signature = $common_storage->get( 'platform_user_signature' );

		$token_data = $common_storage->get( 'access-token', false );
		if ( $token_data instanceof Brizy_Editor_API_AccessToken ) {
			$this->token = $token_data;
			$common_storage->set( 'access-token', $token_data->convertToOptionValue() );
		} elseif ( is_array( $token_data ) ) {
			$this->token = Brizy_Editor_API_AccessToken::createFromSerializedData( $token_data );
		}
	}

	/**
	 * @return Brizy_Editor_User
	 * @throws Brizy_Editor_Exceptions_ServiceUnavailable
	 * @throws Exception
	 */
	public static function get() {

		if ( self::$instance ) {
			return self::$instance;
		}

		$user = null;

		try {
			$user = new Brizy_Editor_User( Brizy_Editor_Storage_Common::instance() );
		} catch ( Brizy_Editor_Exceptions_NotFound $e ) {

			Brizy_Logger::instance()->notice( 'New user created' );
			Brizy_Editor_Storage_Common::instance()->set( 'platform_user_local', true );
			Brizy_Editor_Storage_Common::instance()->set( 'platform_user_id', uniqid( 'user', true ) );
			Brizy_Editor_Storage_Common::instance()->set( 'platform_user_email', self::generateRandomEmail() );
			Brizy_Editor_Storage_Common::instance()->set( 'platform_user_signature', Brizy_Editor_Signature::get() );

			$user = new Brizy_Editor_User( Brizy_Editor_Storage_Common::instance() );
		}

		return self::$instance = $user;
	}

	public static function reload() {
		return self::$instance = new self( Brizy_Editor_Storage_Common::instance() );
	}

	/**
	 * @return string
	 */
	static protected function generateRandomEmail() {
		$uniqid = 'brizy-' . md5( uniqid( '', true ) );

		return $uniqid . '@brizy.io';
	}


	public static function is_administrator() {

		if ( ! is_user_logged_in() ) {
			return false;
		}

		return current_user_can( 'manage_options' ) || is_super_admin();
	}

	/**
	 * Whether the current user (or visitor) is allowed to see the content of a post.
	 *
	 * It must be checked wherever the id of the post comes from the request or from the content the user
	 * writes (placeholder attributes): being allowed to use the editor does not give access to any post.
	 *
	 * @param int|WP_Post $post
	 *
	 * @return bool
	 */
	public static function can_read_post( $post ) {

		// get_post() falls back to the global post when the value is empty.
		$post = empty( $post ) ? null : get_post( $post );

		if ( ! $post instanceof WP_Post ) {
			return false;
		}

		if ( self::is_administrator() ) {
			return true;
		}

		if ( ! is_post_type_viewable( $post->post_type ) ) {
			// The published layout entities of the plugin are rendered for visitors anyway.
			if ( $post->post_status === 'publish' && in_array( $post->post_type, [
				Brizy_Admin_Templates::CP_TEMPLATE,
				Brizy_Admin_Popups_Main::CP_POPUP,
				Brizy_Admin_Blocks_Main::CP_GLOBAL,
			], true ) ) {
				return true;
			}

			// The `read_post` capability is granted for any published post, even when the post type is not
			// public (i.e. WooCommerce coupons), so it can not be used for the types that have no public view.
			return current_user_can( 'edit_post', $post->ID );
		}

		$status = get_post_status_object( get_post_status( $post ) );

		if ( $status && $status->public ) {
			return true;
		}

		return current_user_can( 'read_post', $post->ID );
	}

	/**
	 * Whether the current user is allowed to list the posts of a post type.
	 *
	 * @param string $postType
	 *
	 * @return bool
	 */
	public static function can_list_post_type( $postType ) {

		if ( ! is_string( $postType ) || ! ( $type = get_post_type_object( $postType ) ) ) {
			return false;
		}

		return is_post_type_viewable( $type ) || current_user_can( $type->cap->edit_posts );
	}

	public static function is_user_allowed($post_id = null) {

		if ( ! is_user_logged_in() ) {
			return false;
		}

		if ( Brizy_Editor_User::is_administrator() ) {
			return true;
		}

		if ( $post_id ) {
			return current_user_can( 'edit_post', $post_id );
		}

		if ( is_null( self::$is_allowed_for_current_user ) ) {
			self::$is_allowed_for_current_user =
				(
					current_user_can( 'edit_posts' ) &&
					(current_user_can( Brizy_Admin_Capabilities::CAP_EDIT_WHOLE_PAGE ) || current_user_can( Brizy_Admin_Capabilities::CAP_EDIT_CONTENT_ONLY ))
				);


		}
		return self::$is_allowed_for_current_user;
	}

	protected function get_token() {
		return $this->token;
	}

	protected function get_client() {
		return new Brizy_Editor_API_Client( $this->get_token() );
	}

	/**
	 * @return string
	 */
	public function getPlatformUserId() {
		return $this->platform_user_id;
	}

	/**
	 * @return string
	 */
	public function getPlatformUserEmail() {
		return $this->platform_user_email;
	}

	/**
	 * @return string
	 */
	public function getPlatformUserSignature() {
		return $this->platform_user_signature;
	}
}
