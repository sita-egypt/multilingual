<?php
/**
 * Database layer: original strings and their translations.
 *
 * Tables:
 *  {prefix}mlg_strings       id, hash (md5 of original), original, url, created
 *  {prefix}mlg_translations  string_id, lang, translated, status (1 = machine, 2 = human), updated
 *
 * @package MultiLingual
 */

defined( 'ABSPATH' ) || exit;

class MLG_DB {

	const STATUS_MACHINE = 1;
	const STATUS_HUMAN   = 2;

	public static function strings_table() {
		global $wpdb;
		return $wpdb->prefix . 'mlg_strings';
	}

	public static function translations_table() {
		global $wpdb;
		return $wpdb->prefix . 'mlg_translations';
	}

	public static function install() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$charset = $wpdb->get_charset_collate();
		$s       = self::strings_table();
		$t       = self::translations_table();

		dbDelta(
			"CREATE TABLE {$s} (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				hash char(32) NOT NULL,
				original longtext NOT NULL,
				url varchar(255) NOT NULL DEFAULT '',
				created datetime NOT NULL DEFAULT '1970-01-01 00:00:00',
				PRIMARY KEY  (id),
				UNIQUE KEY hash (hash)
			) {$charset};"
		);
		dbDelta(
			"CREATE TABLE {$t} (
				string_id bigint(20) unsigned NOT NULL,
				lang varchar(20) NOT NULL,
				translated longtext NOT NULL,
				status tinyint(1) NOT NULL DEFAULT 2,
				updated datetime NOT NULL DEFAULT '1970-01-01 00:00:00',
				PRIMARY KEY  (string_id,lang),
				KEY lang (lang)
			) {$charset};"
		);
		update_option( 'mlg_db_version', MLG_DB_VERSION, false );
	}

	public static function maybe_install() {
		if ( get_option( 'mlg_db_version' ) !== MLG_DB_VERSION ) {
			self::install();
		}
	}

	public static function hash( $original ) {
		return md5( $original );
	}

	/**
	 * Look up translations for many originals in one go.
	 *
	 * @param string[] $originals Normalized original strings.
	 * @param string   $lang      Target language code.
	 * @param bool     $collect   Insert originals that are not in the database yet.
	 * @param string   $url       Page path the strings were seen on (stored for new strings only).
	 * @return array [ 'translations' => original => translation, 'untranslated' => original[] ]
	 */
	public static function lookup( array $originals, $lang, $collect = false, $url = '' ) {
		global $wpdb;
		$s = self::strings_table();
		$t = self::translations_table();

		$by_hash = array();
		foreach ( $originals as $o ) {
			$by_hash[ self::hash( $o ) ] = $o;
		}

		$found        = array();
		$translations = array();
		foreach ( array_chunk( array_keys( $by_hash ), 300 ) as $chunk ) {
			$ph   = implode( ',', array_fill( 0, count( $chunk ), '%s' ) );
			$sql  = "SELECT s.hash, tr.translated FROM {$s} s LEFT JOIN {$t} tr ON tr.string_id = s.id AND tr.lang = %s WHERE s.hash IN ({$ph})";
			$rows = $wpdb->get_results( $wpdb->prepare( $sql, array_merge( array( $lang ), $chunk ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
			foreach ( (array) $rows as $row ) {
				$found[ $row->hash ] = true;
				if ( null !== $row->translated && '' !== $row->translated ) {
					$translations[ $by_hash[ $row->hash ] ] = $row->translated;
				}
			}
		}

		$missing = array_diff_key( $by_hash, $found );
		if ( $collect && $missing ) {
			// Cap writes per request so a single page view can never flood the table.
			self::insert_originals( array_slice( $missing, 0, (int) apply_filters( 'mlg_max_new_strings_per_request', 300 ), true ), $url );
		}

		$untranslated = array();
		foreach ( $by_hash as $original ) {
			if ( ! isset( $translations[ $original ] ) ) {
				$untranslated[] = $original;
			}
		}

		return array(
			'translations' => $translations,
			'untranslated' => $untranslated,
		);
	}

	/**
	 * Translations of many originals in every given language (editor preview).
	 *
	 * @return array original => [ 't' => lang => text, 's' => lang => status ]
	 */
	public static function lookup_all( array $originals, array $langs, $collect = false, $url = '' ) {
		global $wpdb;
		$s = self::strings_table();
		$t = self::translations_table();

		$by_hash = array();
		foreach ( $originals as $o ) {
			$by_hash[ self::hash( $o ) ] = $o;
		}
		$out   = array();
		$found = array();
		foreach ( array_chunk( array_keys( $by_hash ), 300 ) as $chunk ) {
			$ph   = implode( ',', array_fill( 0, count( $chunk ), '%s' ) );
			$rows = $wpdb->get_results( $wpdb->prepare( "SELECT s.hash, tr.lang, tr.translated, tr.status FROM {$s} s LEFT JOIN {$t} tr ON tr.string_id = s.id WHERE s.hash IN ({$ph})", $chunk ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
			foreach ( (array) $rows as $row ) {
				$found[ $row->hash ] = true;
				if ( null !== $row->lang && in_array( $row->lang, $langs, true ) ) {
					$o                           = $by_hash[ $row->hash ];
					$out[ $o ]['t'][ $row->lang ] = $row->translated;
					$out[ $o ]['s'][ $row->lang ] = (int) $row->status;
				}
			}
		}
		$missing = array_diff_key( $by_hash, $found );
		if ( $collect && $missing ) {
			self::insert_originals( array_slice( $missing, 0, (int) apply_filters( 'mlg_max_new_strings_per_request', 300 ), true ), $url );
		}
		return $out;
	}

	/**
	 * All translations of the given string ids.
	 *
	 * @return array id => [ 't' => lang => text, 's' => lang => status ]
	 */
	public static function translations_for_ids( array $ids ) {
		global $wpdb;
		$ids = array_filter( array_map( 'intval', $ids ) );
		if ( ! $ids ) {
			return array();
		}
		$rows = $wpdb->get_results( 'SELECT string_id, lang, translated, status FROM ' . self::translations_table() . ' WHERE string_id IN (' . implode( ',', $ids ) . ')' ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$out  = array();
		foreach ( (array) $rows as $row ) {
			$out[ (int) $row->string_id ]['t'][ $row->lang ] = $row->translated;
			$out[ (int) $row->string_id ]['s'][ $row->lang ] = (int) $row->status;
		}
		return $out;
	}

	/**
	 * @param array  $by_hash hash => original.
	 * @param string $url     Page path.
	 */
	public static function insert_originals( array $by_hash, $url = '' ) {
		global $wpdb;
		$s   = self::strings_table();
		$now = current_time( 'mysql', true );
		$url = substr( (string) $url, 0, 255 );
		foreach ( array_chunk( $by_hash, 100, true ) as $chunk ) {
			$values = array();
			$args   = array();
			foreach ( $chunk as $hash => $original ) {
				$values[] = '(%s,%s,%s,%s)';
				array_push( $args, $hash, $original, $url, $now );
			}
			$sql = "INSERT IGNORE INTO {$s} (hash, original, url, created) VALUES " . implode( ',', $values );
			$wpdb->query( $wpdb->prepare( $sql, $args ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		}
	}

	/**
	 * Get (or create) the id of an original string.
	 */
	public static function string_id( $original, $create = true ) {
		global $wpdb;
		$s    = self::strings_table();
		$hash = self::hash( $original );
		$id   = $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$s} WHERE hash = %s", $hash ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		if ( ! $id && $create ) {
			self::insert_originals( array( $hash => $original ) );
			$id = $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$s} WHERE hash = %s", $hash ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		}
		return $id ? (int) $id : 0;
	}

	public static function save_translation( $string_id, $lang, $translated, $status = self::STATUS_HUMAN ) {
		global $wpdb;
		$t = self::translations_table();
		if ( '' === trim( (string) $translated ) ) {
			return $wpdb->delete( $t, array( 'string_id' => (int) $string_id, 'lang' => $lang ) );
		}
		return $wpdb->replace(
			$t,
			array(
				'string_id'  => (int) $string_id,
				'lang'       => $lang,
				'translated' => $translated,
				'status'     => (int) $status,
				'updated'    => current_time( 'mysql', true ),
			),
			array( '%d', '%s', '%s', '%d', '%s' )
		);
	}

	public static function save_translation_for_original( $original, $lang, $translated, $status = self::STATUS_HUMAN ) {
		$id = self::string_id( $original );
		return $id ? self::save_translation( $id, $lang, $translated, $status ) : false;
	}

	public static function delete_strings( array $ids ) {
		global $wpdb;
		$ids = array_filter( array_map( 'intval', $ids ) );
		if ( ! $ids ) {
			return;
		}
		$in = implode( ',', $ids );
		$wpdb->query( 'DELETE FROM ' . self::translations_table() . " WHERE string_id IN ({$in})" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$wpdb->query( 'DELETE FROM ' . self::strings_table() . " WHERE id IN ({$in})" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}

	/**
	 * Query strings for the admin editor.
	 *
	 * @param array $args lang, search, status (all|untranslated|translated), hashes (array|null), per_page, page.
	 * @return array [ 'rows' => objects(id, original, url, translated, status), 'total' => int ]
	 */
	public static function query( array $args ) {
		global $wpdb;
		$args = wp_parse_args(
			$args,
			array(
				'lang'     => '',
				'search'   => '',
				'status'   => 'all',
				'hashes'   => null,
				'per_page' => 30,
				'page'     => 1,
			)
		);
		$s     = self::strings_table();
		$t     = self::translations_table();
		$where = array( '1=1' );
		$vals  = array( $args['lang'] );

		if ( '' !== $args['search'] ) {
			$like    = '%' . $wpdb->esc_like( $args['search'] ) . '%';
			$where[] = '(s.original LIKE %s OR tr.translated LIKE %s)';
			array_push( $vals, $like, $like );
		}
		if ( 'untranslated' === $args['status'] ) {
			$where[] = 'tr.string_id IS NULL';
		} elseif ( 'translated' === $args['status'] ) {
			$where[] = 'tr.string_id IS NOT NULL';
		} elseif ( 'machine' === $args['status'] ) {
			$where[] = 'tr.status = ' . self::STATUS_MACHINE;
		}
		if ( is_array( $args['hashes'] ) ) {
			if ( ! $args['hashes'] ) {
				return array( 'rows' => array(), 'total' => 0 );
			}
			$where[] = 's.hash IN (' . implode( ',', array_fill( 0, count( $args['hashes'] ), '%s' ) ) . ')';
			$vals    = array_merge( $vals, array_values( $args['hashes'] ) );
		}

		$from   = "FROM {$s} s LEFT JOIN {$t} tr ON tr.string_id = s.id AND tr.lang = %s WHERE " . implode( ' AND ', $where );
		$total  = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) {$from}", $vals ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		$limit  = max( 1, (int) $args['per_page'] );
		$offset = max( 0, ( (int) $args['page'] - 1 ) * $limit );
		$rows   = $wpdb->get_results( $wpdb->prepare( "SELECT s.id, s.original, s.url, tr.translated, tr.status {$from} ORDER BY s.id ASC LIMIT {$limit} OFFSET {$offset}", $vals ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared

		return array(
			'rows'  => (array) $rows,
			'total' => $total,
		);
	}

	public static function stats( $lang ) {
		global $wpdb;
		$s     = self::strings_table();
		$t     = self::translations_table();
		$total = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$s}" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$done  = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$t} WHERE lang = %s", $lang ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return array( 'total' => $total, 'translated' => $done );
	}

	public static function drop_tables() {
		global $wpdb;
		$wpdb->query( 'DROP TABLE IF EXISTS ' . self::translations_table() ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$wpdb->query( 'DROP TABLE IF EXISTS ' . self::strings_table() ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}
}
