<?php

use BrizyPlaceholders\ContentPlaceholder;

class Brizy_Content_Placeholders_UniquePageUrl extends Brizy_Content_Placeholders_Simple {


	/**
	 * Brizy_Content_Placeholders_Simple constructor.
	 *
	 * @param $label
	 * @param $placeholder
	 * @param $value
	 * @param string $display
	 */
	public function __construct( $label, $placeholder = 'brizy_dc_current_page_unique_url', $value = null, $display = Brizy_Content_Placeholders_Abstract::DISPLAY_INLINE ) {
		$this->setLabel( $label );
		$this->setPlaceholder( $placeholder );
		$this->setDisplay( $display );

		$this->value = null;
	}

	/**
	 * @param ContentPlaceholder $contentPlaceholder
	 * @param Brizy_Content_Context $context
	 *
	 * @return mixed|string
	 */
    public function getValue(\BrizyPlaceholders\ContextInterface $context, ContentPlaceholder $contentPlaceholder) {

		global $wp;

		if ( $this->isEntityDenied( $contentPlaceholder ) ) {
			return '';
		}

		$url = home_url( add_query_arg(array(), $wp->request) );

		$closure = function () {
			return false;
		};

		add_filter( 'pre_term_link', $closure );

		if(!($object = $this->getEntity($contentPlaceholder)))
		{
			$object = get_queried_object();
		}

		if(is_archive()) {
			$url = add_query_arg( urlencode_deep( $wp->query_vars ), home_url() );
		}

		if ( $object instanceof WP_User ) {
			$file = home_url( '/' );
			$url = $file . '?author=' . $object->ID;
		}

		if ( $object instanceof WP_Post ) {
			// The guid is stored entity-encoded (&#038;). Decode it so the value is escaped exactly once below.
			$url = html_entity_decode( $object->guid, ENT_QUOTES, 'UTF-8' );
		}

		if ( $object instanceof WP_Term ) {
			$url = get_term_link( $object );
		}

		remove_filter( 'pre_term_link', $closure );

		// The url can be built from the incoming request. esc_url_raw() drops or encodes the characters
		// that could close the attribute or start a shortcode/placeholder, and htmlspecialchars() encodes
		// every ampersand so that no entity sent in the request survives as an entity in the output.
		return htmlspecialchars( esc_url_raw( $url ), ENT_QUOTES, 'UTF-8' );
	}


}