<?php

/**
 * Files uploaded through forms used to be registered as media library attachments with the
 * 'inherit' status, which exposed them to anonymous visitors through /wp/v2/media.
 * Make those attachments private. The files keep their URLs, so the links saved in leads still work.
 *
 * An upload the site owner picked in the editor is skipped: the editor resolves the media
 * by its uid among the 'inherit' attachments only, and the file is shown on the site anyway.
 */
class Brizy_Admin_Migrations_FormUploadsPrivateMigration implements Brizy_Admin_Migrations_MigrationInterface {

	/**
	 * @return string
	 */
	public function getVersion() {
		return '2.8.28';
	}

	public function getPriority() {
		return 10;
	}

	/**
	 * @throws Exception
	 */
	public function execute() {
		global $wpdb;

		$ids = $wpdb->get_col(
			"SELECT p.ID FROM {$wpdb->posts} p
			 JOIN {$wpdb->postmeta} pm ON pm.post_id = p.ID AND pm.meta_key = 'brizy-form-upload'
			 WHERE p.post_type = 'attachment' AND p.post_status = 'inherit'
			 AND NOT EXISTS (
				SELECT 1 FROM {$wpdb->postmeta} used
				WHERE used.post_id = p.ID AND used.meta_key IN ('brizy_attachment_uid', 'brizy_post_uid')
			 )"
		);

		if ( $wpdb->last_error ) {
			throw new Exception( 'Unable to read the form uploads: ' . $wpdb->last_error );
		}

		$ids = array_unique( array_map( 'intval', $ids ) );

		foreach ( array_chunk( $ids, 500 ) as $chunk ) {
			$result = $wpdb->query(
				"UPDATE {$wpdb->posts} SET post_status = 'private' WHERE ID IN (" . implode( ',', $chunk ) . ')'
			);

			// the runner rolls back and retries the migration on the next request
			if ( $result === false ) {
				throw new Exception( 'Unable to make the form uploads private: ' . $wpdb->last_error );
			}
		}

		array_map( 'clean_post_cache', $ids );
	}
}
