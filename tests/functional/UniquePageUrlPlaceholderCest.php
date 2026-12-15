<?php

/**
 * The current page unique url is built from the incoming request when the page has no queried post, term or user
 * (404, search, date and post type archives). The value must never be able to leave the attribute it is printed in,
 * nor start a shortcode or a placeholder.
 */
class UniquePageUrlPlaceholderCest {

	const TEMPLATE = '<div data-href="{{ brizy_dc_current_page_unique_url }}"></div>';

	private $wpRequest;
	private $wpQueryVars;
	private $wpQuery;
	private $wpTheQuery;

	public function _before( FunctionalTester $I ) {
		global $wp, $wp_query, $wp_the_query;

		wp_cache_flush();

		$this->wpRequest   = $wp->request;
		$this->wpQueryVars = $wp->query_vars;
		$this->wpQuery     = $wp_query;
		$this->wpTheQuery  = $wp_the_query;

		$wp->request    = '';
		$wp->query_vars = [];
		$wp_query       = new WP_Query();
		$wp_the_query   = $wp_query;

		add_shortcode( 'brz_marker', function () {
			return 'MARKER_RAN';
		} );
	}

	public function _after( FunctionalTester $I ) {
		global $wp, $wp_query, $wp_the_query;

		remove_shortcode( 'brz_marker' );

		$wp->request    = $this->wpRequest;
		$wp->query_vars = $this->wpQueryVars;
		$wp_query       = $this->wpQuery;
		$wp_the_query   = $this->wpTheQuery;
	}

	private function compile() {
		return apply_filters( 'brizy_content', self::TEMPLATE, Brizy_Editor_Project::get(), null );
	}

	private function getHref( $html ) {
		return preg_match( '/data-href="([^"]*)"/', $html, $matches ) ? $matches[1] : null;
	}

	/**
	 * The url as the browser reads it from the attribute.
	 */
	private function getDecodedHref() {
		return html_entity_decode( $this->getHref( $this->compile() ), ENT_QUOTES, 'UTF-8' );
	}

	private function assertValueIsContained( FunctionalTester $I ) {
		$compiled = $this->compile();
		$href     = $this->getHref( $compiled );

		$I->assertNotNull( $href, 'The attribute must be present' );
		$I->assertEquals( 2, substr_count( $compiled, '"' ), 'The value must not close the attribute' );
		$I->assertStringNotContainsString( '<b>', $compiled, 'The value must not add markup' );
		$I->assertDoesNotMatchRegularExpression( '/[\[\]{}]/', $href, 'The value must not contain raw brackets or braces' );
		$I->assertDoesNotMatchRegularExpression(
			'/[\[\]{}"<>]/',
			html_entity_decode( $href, ENT_QUOTES, 'UTF-8' ),
			'The value must stay harmless after the entities are decoded once'
		);
		$I->assertStringNotContainsString(
			'MARKER_RAN',
			apply_filters( 'the_content', $compiled ),
			'A shortcode sent in the request must not be executed'
		);
	}

	public function requestPathWithShortcodeTest( FunctionalTester $I ) {
		global $wp, $wp_query;

		$wp->request      = 'x/[brz_marker]';
		$wp_query->is_404 = true;

		$this->assertValueIsContained( $I );
	}

	public function requestPathWithPlaceholderQuotesAndEntitiesTest( FunctionalTester $I ) {
		global $wp, $wp_query;

		$wp->request      = 'x/{{ brizy_dc_page_language }}/"><b>/&#91;brz_marker&#93;';
		$wp_query->is_404 = true;

		$this->assertValueIsContained( $I );
		$I->assertStringNotContainsString( get_locale(), $this->compile(), 'A placeholder sent in the request must not be resolved' );
	}

	public function archiveQueryVarValueTest( FunctionalTester $I ) {
		global $wp, $wp_query;

		$wp->query_vars       = [ 'post_type' => 'post', 's' => '[brz_marker] "><b> &#91;brz_marker&#93; a&b=c#d' ];
		$wp_query->is_archive = true;

		$this->assertValueIsContained( $I );
		$I->assertStringNotContainsString( '&b=c', $this->getDecodedHref(), 'A value must not add a query parameter' );
	}

	public function archiveQueryVarNestedKeyTest( FunctionalTester $I ) {
		global $wp, $wp_query;

		$wp->query_vars       = [ 'post_type' => [ '[brz_marker] "><b>' => 'x' ] ];
		$wp_query->is_archive = true;

		$this->assertValueIsContained( $I );
	}

	public function regularRequestPathIsKeptTest( FunctionalTester $I ) {
		global $wp, $wp_query;

		$wp->request      = '2024/05/hello-world';
		$wp_query->is_404 = true;

		$I->assertEquals( home_url() . '/2024/05/hello-world', $this->getDecodedHref() );
	}

	public function regularArchiveUrlIsKeptTest( FunctionalTester $I ) {
		global $wp, $wp_query;

		$wp->query_vars       = [ 'year' => '2024', 'monthnum' => '05' ];
		$wp_query->is_archive = true;

		$I->assertEquals( home_url() . '?year=2024&monthnum=05', $this->getDecodedHref() );
	}

	public function postGuidStoredWithEntityIsKeptTest( FunctionalTester $I ) {
		global $wp_query;

		$wp_query->queried_object = new WP_Post( (object) [
			'ID'   => 0,
			'guid' => 'http://example.test/?post_type=book&#038;p=12',
		] );
		$wp_query->is_singular    = true;

		$I->assertEquals( 'http://example.test/?post_type=book&p=12', $this->getDecodedHref() );
	}

	public function authorUrlIsKeptTest( FunctionalTester $I ) {
		global $wp_query;

		$wp_query->queried_object = new WP_User( 1 );
		$wp_query->is_archive     = true;
		$wp_query->is_author      = true;

		$I->assertEquals( home_url( '/' ) . '?author=1', $this->getDecodedHref() );
	}
}
