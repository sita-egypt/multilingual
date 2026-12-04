<?php
/**
 * Optional machine translation through Google Cloud Translation (v2) or DeepL.
 *
 * @package MultiLingual
 */

defined( 'ABSPATH' ) || exit;

class MLG_Machine {

	public static function is_configured() {
		return in_array( MLG_Settings::get( 'mt_provider' ), array( 'google', 'deepl' ), true ) && '' !== trim( (string) MLG_Settings::get( 'mt_key' ) );
	}

	/**
	 * Translate a list of strings.
	 *
	 * @param string[] $texts  Plain-text strings.
	 * @param string   $target Target language code.
	 * @return array|WP_Error original => translation.
	 */
	public static function translate( array $texts, $target ) {
		$texts = array_values( array_unique( array_filter( $texts, 'strlen' ) ) );
		if ( ! $texts ) {
			return array();
		}
		if ( ! self::is_configured() ) {
			return new WP_Error( 'mlg_mt_not_configured', __( 'Machine translation is not configured.', 'multilingual' ) );
		}
		if ( self::limit_reached() ) {
			return new WP_Error( 'mlg_mt_limit', __( 'The daily machine translation character limit has been reached.', 'multilingual' ) );
		}
		$source = MLG_Settings::language( MLG_Settings::default_language() );
		$dest   = MLG_Settings::language( $target );
		if ( ! $source || ! $dest ) {
			return new WP_Error( 'mlg_mt_language', __( 'Unknown language.', 'multilingual' ) );
		}

		$out = array();
		foreach ( array_chunk( $texts, 50 ) as $chunk ) {
			// Sent as HTML so words from "Exclude strings from automatic translation" can be protected with translate="no".
			// Translation blocks send their {n} placeholders as <span data-i="n"> so the engine keeps them.
			$payload = array();
			foreach ( $chunk as $text ) {
				$payload[] = MLG_Blocks::is_key( $text ) ? MLG_Blocks::to_machine( $text, array( __CLASS__, 'protect' ) ) : self::protect( $text );
			}
			// Reserve the characters first, so parallel requests can never pass the daily limit together.
			$chars = self::count_chars( $chunk );
			if ( ! self::reserve( $chars ) ) {
				return $out ? $out : new WP_Error( 'mlg_mt_limit', __( 'The daily machine translation character limit has been reached.', 'multilingual' ) );
			}
			$result = 'deepl' === MLG_Settings::get( 'mt_provider' )
				? self::deepl( $payload, $source['mt'], $dest['mt'] )
				: self::google( $payload, $source['mt'], $dest['mt'] );
			if ( is_wp_error( $result ) ) {
				self::reserve( -$chars ); // Nothing was translated: give the characters back.
				return $out ? $out : $result;
			}
			foreach ( $chunk as $i => $original ) {
				if ( ! isset( $result[ $i ] ) || '' === $result[ $i ] ) {
					continue;
				}
				if ( MLG_Blocks::is_key( $original ) ) {
					$text = MLG_Blocks::from_machine( $result[ $i ] );
					if ( MLG_Blocks::valid( $original, $text ) ) {
						$out[ $original ] = $text;
					}
					continue;
				}
				$out[ $original ] = trim( html_entity_decode( wp_strip_all_tags( $result[ $i ] ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ) );
			}
		}
		return $out;
	}

	/**
	 * Escape a text for HTML-mode translation and wrap excluded words in translate="no".
	 */
	public static function protect( $text ) {
		$html  = htmlspecialchars( $text, ENT_NOQUOTES, 'UTF-8' );
		$words = MLG_Settings::list_setting( 'mt_exclude_strings' );
		if ( $words ) {
			usort(
				$words,
				function ( $a, $b ) {
					return strlen( $b ) - strlen( $a );
				}
			);
			$quoted = array_map(
				function ( $w ) {
					return preg_quote( htmlspecialchars( $w, ENT_NOQUOTES, 'UTF-8' ), '/' );
				},
				$words
			);
			$html   = preg_replace( '/(' . implode( '|', $quoted ) . ')/iu', '<span translate="no" class="notranslate">$1</span>', $html );
		}
		return $html;
	}

	/**
	 * Whether texts may be machine-translated automatically during this page view.
	 */
	public static function auto_allowed() {
		if ( ! MLG_Settings::get( 'auto_translate' ) || ! self::is_configured() ) {
			return false;
		}
		if ( MLG_Settings::get( 'mt_block_crawlers' ) ) {
			$ua = isset( $_SERVER['HTTP_USER_AGENT'] ) ? strtolower( sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) ) : '';
			if ( '' === $ua || preg_match( '/bot|crawl|spider|slurp|facebookexternalhit|bingpreview|mediapartners|curl|wget|python|httpclient|headless|lighthouse/', $ua ) ) {
				return false;
			}
		}
		return ! self::limit_reached();
	}

	/**
	 * Today's usage counter: one option per day (UTC), e.g. mlg_mt_chars_20261205.
	 * It is read and changed with single SQL statements, never through the options cache,
	 * so concurrent requests cannot overwrite each other's counts.
	 */
	private static function usage_key() {
		return 'mlg_mt_chars_' . gmdate( 'Ymd' );
	}

	/**
	 * Characters machine-translated today.
	 */
	public static function usage_today() {
		global $wpdb;
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", self::usage_key() ) );
	}

	public static function limit_reached() {
		$limit = (int) MLG_Settings::get( 'mt_char_limit', 0 );
		return $limit > 0 && self::usage_today() >= $limit;
	}

	private static function count_chars( array $texts ) {
		$chars = 0;
		foreach ( $texts as $t ) {
			$chars += function_exists( 'mb_strlen' ) ? mb_strlen( $t ) : strlen( $t );
		}
		return $chars;
	}

	/**
	 * Atomically add characters to today's usage if the daily limit allows it.
	 * A negative number gives characters back.
	 *
	 * @param int $chars Characters.
	 * @return bool Whether they were reserved.
	 */
	private static function reserve( $chars ) {
		global $wpdb;
		$chars = (int) $chars;
		$key   = self::usage_key();
		// Create today's counter (and drop older days) the first time it is needed.
		if ( $wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, '0', 'no')", $key ) ) ) {
			$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s AND option_name <> %s", $wpdb->esc_like( 'mlg_mt_chars_' ) . '%', $key ) );
			delete_option( 'mlg_mt_usage' ); // Counter of version 1.0.0.
		}
		if ( $chars <= 0 ) {
			$wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->options} SET option_value = GREATEST( 0, CAST( option_value AS SIGNED ) + %d ) WHERE option_name = %s", $chars, $key ) );
			return true;
		}
		$limit = max( 0, (int) MLG_Settings::get( 'mt_char_limit', 0 ) );
		return (bool) $wpdb->query(
			$wpdb->prepare(
				"UPDATE {$wpdb->options} SET option_value = CAST( option_value AS SIGNED ) + %d WHERE option_name = %s AND ( %d = 0 OR CAST( option_value AS SIGNED ) + %d <= %d )",
				$chars,
				$key,
				$limit,
				$chars,
				$limit
			)
		);
	}

	/**
	 * Check the configured engine and key with a tiny request.
	 *
	 * @return true|WP_Error
	 */
	public static function test() {
		$langs = MLG_Settings::translation_languages();
		if ( ! $langs ) {
			return new WP_Error( 'mlg_mt_language', __( 'Add a translation language first.', 'multilingual' ) );
		}
		$source = MLG_Settings::language( MLG_Settings::default_language() );
		$dest   = reset( $langs );
		$result = 'deepl' === MLG_Settings::get( 'mt_provider' )
			? self::deepl( array( 'Hello' ), $source['mt'], $dest['mt'] )
			: self::google( array( 'Hello' ), $source['mt'], $dest['mt'] );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		return isset( $result[0] ) && '' !== $result[0] ? true : new WP_Error( 'mlg_mt_empty', __( 'The engine returned an empty response.', 'multilingual' ) );
	}

	private static function google( array $texts, $source, $target ) {
		$response = wp_remote_post(
			'https://translation.googleapis.com/language/translate/v2?key=' . rawurlencode( trim( MLG_Settings::get( 'mt_key' ) ) ),
			array(
				'timeout' => 20,
				'headers' => array( 'Content-Type' => 'application/json; charset=utf-8' ),
				'body'    => wp_json_encode(
					array(
						'q'      => $texts,
						'source' => $source,
						'target' => $target,
						'format' => 'html',
					)
				),
			)
		);
		$data = self::decode( $response );
		if ( is_wp_error( $data ) ) {
			return $data;
		}
		if ( empty( $data['data']['translations'] ) ) {
			return new WP_Error( 'mlg_mt_google', isset( $data['error']['message'] ) ? $data['error']['message'] : 'Google Translate error' );
		}
		return array_map(
			function ( $t ) {
				return $t['translatedText'];
			},
			$data['data']['translations']
		);
	}

	private static function deepl( array $texts, $source, $target ) {
		$key    = trim( MLG_Settings::get( 'mt_key' ) );
		$host   = ':fx' === substr( $key, -3 ) ? 'https://api-free.deepl.com' : 'https://api.deepl.com';
		$target = strtoupper( $target );
		$map    = array( 'EN' => 'EN-US', 'PT' => 'PT-PT', 'ZH-CN' => 'ZH-HANS', 'ZH-TW' => 'ZH-HANT' );
		$target = isset( $map[ $target ] ) ? $map[ $target ] : $target;

		$response = wp_remote_post(
			$host . '/v2/translate',
			array(
				'timeout' => 20,
				'headers' => array(
					'Authorization' => 'DeepL-Auth-Key ' . $key,
					'Content-Type'  => 'application/json',
				),
				'body'    => wp_json_encode(
					array(
						'text'        => $texts,
						'source_lang' => strtoupper( substr( $source, 0, 2 ) ),
						'target_lang' => $target,
						'tag_handling' => 'html',
					)
				),
			)
		);
		$data = self::decode( $response );
		if ( is_wp_error( $data ) ) {
			return $data;
		}
		if ( empty( $data['translations'] ) ) {
			return new WP_Error( 'mlg_mt_deepl', isset( $data['message'] ) ? $data['message'] : 'DeepL error' );
		}
		return wp_list_pluck( $data['translations'], 'text' );
	}

	private static function decode( $response ) {
		if ( is_wp_error( $response ) ) {
			return $response;
		}
		$code = wp_remote_retrieve_response_code( $response );
		$data = json_decode( wp_remote_retrieve_body( $response ), true );
		if ( $code >= 400 ) {
			$msg = 'HTTP ' . $code;
			if ( isset( $data['error']['message'] ) ) {
				$msg .= ': ' . $data['error']['message'];
			} elseif ( isset( $data['message'] ) ) {
				$msg .= ': ' . $data['message'];
			}
			return new WP_Error( 'mlg_mt_http', $msg );
		}
		return is_array( $data ) ? $data : new WP_Error( 'mlg_mt_json', 'Invalid response' );
	}

	/**
	 * Translate and store strings. Returns original => translation for those that succeeded.
	 *
	 * Only strings already in the strings list are translated: this never adds strings,
	 * so it cannot be used to fill the list (or spend the engine budget) with arbitrary text.
	 */
	public static function translate_and_store( array $originals, $lang ) {
		$originals = array_keys( MLG_DB::known( $originals ) );
		if ( ! $originals ) {
			return array();
		}
		$result = self::translate( $originals, $lang );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		foreach ( $result as $original => $translated ) {
			$id = MLG_DB::string_id( $original, false );
			if ( $id ) {
				MLG_DB::save_translation( $id, $lang, $translated, MLG_DB::STATUS_MACHINE );
			}
		}
		return $result;
	}
}
