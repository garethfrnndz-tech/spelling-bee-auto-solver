<?php
/**
 * Fetch word definitions and synonyms from public dictionary APIs.
 *
 * @package Spelling_Bee_Auto_Solver
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class SBAS_Dictionary_API
 */
class SBAS_Dictionary_API {

	const DATAMUSE_API = 'https://api.datamuse.com/words';
	const FREE_DICT_API = 'https://api.dictionaryapi.dev/api/v2/entries/en/';
	const TIMEOUT       = 12;

	/**
	 * Default HTTP args for dictionary requests.
	 *
	 * @return array<string, mixed>
	 */
	private function http_args() {
		return array(
			'timeout'     => self::TIMEOUT,
			'redirection' => 3,
			'user-agent'  => 'Spelling-Bee-Solver/' . SBAS_VERSION,
			'sslverify'   => apply_filters( 'sbas_dictionary_api_sslverify', true ),
		);
	}

	/**
	 * Fetch definition and synonyms for a single word.
	 *
	 * @param string $word Lowercase word.
	 * @return array{ definition: string, synonyms: string }
	 */
	public function fetch_word_data( $word ) {
		$word = is_string( $word ) ? trim( strtolower( $word ) ) : '';
		if ( $word === '' || preg_match( '/[^a-z]/', $word ) ) {
			return array(
				'definition' => '',
				'synonyms'   => '',
			);
		}

		$cache_key = 'sbas_dict_' . md5( $word );
		$cached    = get_transient( $cache_key );
		if ( is_array( $cached ) && ( ! empty( $cached['definition'] ) || ! empty( $cached['synonyms'] ) ) ) {
			return $cached;
		}

		$result = $this->fetch_from_free_dictionary( $word );
		if ( $result['definition'] === '' && $result['synonyms'] === '' ) {
			$result = $this->fetch_from_datamuse( $word );
		}

		if ( $result['definition'] !== '' || $result['synonyms'] !== '' ) {
			set_transient( $cache_key, $result, WEEK_IN_SECONDS );
		}

		return $result;
	}

	/**
	 * Fetch definitions and synonyms for multiple words.
	 *
	 * @param string[] $words List of lowercase words.
	 * @return array{ definitions: array<string, string>, synonyms: array<string, string> }
	 */
	public function fetch_words_bulk( $words ) {
		$definitions   = array();
		$synonyms      = array();
		$delay_seconds = (float) apply_filters( 'sbas_dictionary_api_delay_seconds', 0.08 );

		foreach ( $words as $word ) {
			$word = is_string( $word ) ? trim( strtolower( $word ) ) : '';
			if ( $word === '' ) {
				continue;
			}
			$data                 = $this->fetch_word_data( $word );
			$definitions[ $word ] = $data['definition'];
			$synonyms[ $word ]    = $data['synonyms'];
			if ( $delay_seconds > 0 ) {
				usleep( (int) ( $delay_seconds * 1000000 ) );
			}
		}

		return array(
			'definitions' => $definitions,
			'synonyms'    => $synonyms,
		);
	}

	/**
	 * Free Dictionary API (dictionaryapi.dev).
	 *
	 * @param string $word Lowercase word.
	 * @return array{ definition: string, synonyms: string }
	 */
	private function fetch_from_free_dictionary( $word ) {
		$url      = self::FREE_DICT_API . rawurlencode( $word );
		$response = wp_remote_get( $url, $this->http_args() );
		if ( is_wp_error( $response ) ) {
			return array(
				'definition' => '',
				'synonyms'   => '',
			);
		}

		$code = (int) wp_remote_retrieve_response_code( $response );
		if ( $code !== 200 ) {
			return array(
				'definition' => '',
				'synonyms'   => '',
			);
		}

		$data = json_decode( wp_remote_retrieve_body( $response ), true );
		if ( ! is_array( $data ) || empty( $data[0] ) || ! is_array( $data[0] ) ) {
			return array(
				'definition' => '',
				'synonyms'   => '',
			);
		}

		$definitions   = array();
		$synonyms_list = array();

		if ( ! empty( $data[0]['meanings'] ) && is_array( $data[0]['meanings'] ) ) {
			foreach ( $data[0]['meanings'] as $meaning ) {
				if ( ! is_array( $meaning ) ) {
					continue;
				}
				if ( ! empty( $meaning['synonyms'] ) && is_array( $meaning['synonyms'] ) ) {
					$synonyms_list = array_merge( $synonyms_list, $meaning['synonyms'] );
				}
				if ( empty( $meaning['definitions'] ) || ! is_array( $meaning['definitions'] ) ) {
					continue;
				}
				foreach ( $meaning['definitions'] as $def_row ) {
					if ( ! is_array( $def_row ) ) {
						continue;
					}
					if ( ! empty( $def_row['definition'] ) && is_string( $def_row['definition'] ) ) {
						$definitions[] = $def_row['definition'];
					}
					if ( ! empty( $def_row['synonyms'] ) && is_array( $def_row['synonyms'] ) ) {
						$synonyms_list = array_merge( $synonyms_list, $def_row['synonyms'] );
					}
				}
			}
		}

		$synonyms_list = array_values( array_unique( array_filter( array_map( 'strval', $synonyms_list ) ) ) );

		return array(
			'definition' => ! empty( $definitions ) ? $this->clean_text( $definitions[0] ) : '',
			'synonyms'   => ! empty( $synonyms_list ) ? $this->clean_text( implode( ', ', array_slice( $synonyms_list, 0, 15 ) ) ) : '',
		);
	}

	/**
	 * Datamuse API fallback.
	 *
	 * @param string $word Lowercase word.
	 * @return array{ definition: string, synonyms: string }
	 */
	private function fetch_from_datamuse( $word ) {
		$definition    = '';
		$synonyms_list = array();

		$defs_url = add_query_arg(
			array(
				'sp'  => $word,
				'md'  => 'd',
				'max' => 1,
			),
			self::DATAMUSE_API
		);

		$response_defs = wp_remote_get( $defs_url, $this->http_args() );
		if ( ! is_wp_error( $response_defs ) && 200 === (int) wp_remote_retrieve_response_code( $response_defs ) ) {
			$data_defs = json_decode( wp_remote_retrieve_body( $response_defs ), true );
			if ( is_array( $data_defs ) && ! empty( $data_defs[0]['defs'] ) && is_array( $data_defs[0]['defs'] ) ) {
				$raw_def = $data_defs[0]['defs'][0];
				if ( is_string( $raw_def ) && $raw_def !== '' ) {
					$parts      = explode( "\t", $raw_def, 2 );
					$definition = $this->clean_text( isset( $parts[1] ) ? $parts[1] : $parts[0] );
				}
			}
		}

		$syn_url = add_query_arg(
			array(
				'rel_syn' => $word,
				'max'     => 15,
			),
			self::DATAMUSE_API
		);

		$response_syn = wp_remote_get( $syn_url, $this->http_args() );
		if ( ! is_wp_error( $response_syn ) && 200 === (int) wp_remote_retrieve_response_code( $response_syn ) ) {
			$data_syn = json_decode( wp_remote_retrieve_body( $response_syn ), true );
			if ( is_array( $data_syn ) ) {
				foreach ( $data_syn as $item ) {
					if ( isset( $item['word'] ) && is_string( $item['word'] ) ) {
						$clean = trim( $item['word'] );
						if ( $clean !== '' ) {
							$synonyms_list[] = $clean;
						}
					}
				}
			}
		}

		$synonyms_list = array_values( array_unique( $synonyms_list ) );

		return array(
			'definition' => $definition,
			'synonyms'   => ! empty( $synonyms_list ) ? $this->clean_text( implode( ', ', array_slice( $synonyms_list, 0, 15 ) ) ) : '',
		);
	}

	/**
	 * Sanitize readable dictionary text without stripping too much.
	 *
	 * @param string $text Raw text.
	 * @return string
	 */
	private function clean_text( $text ) {
		$text = wp_strip_all_tags( (string) $text );
		$text = preg_replace( '/\s+/u', ' ', $text );
		return trim( $text );
	}
}

/**
 * Background fetch of dictionary data for a saved puzzle date.
 *
 * @param string $date Puzzle date YYYY-MM-DD.
 */
function sbas_fetch_puzzle_dictionary( $date ) {
	$date   = SBAS_Puzzle_Storage::resolve_date( $date );
	$puzzle = SBAS_Puzzle_Storage::get_by_key( $date );
	if ( ! $puzzle ) {
		return;
	}

	if ( function_exists( 'set_time_limit' ) ) {
		@set_time_limit( 300 );
	}

	$generator = new SBAS_Generator();
	$updated   = $generator->attach_dictionary_data( $puzzle );

	SBAS_Puzzle_Storage::update_fields(
		$date,
		array(
			'sbas_definitions' => isset( $updated['sbas_definitions'] ) ? $updated['sbas_definitions'] : array(),
			'sbas_synonyms'    => isset( $updated['sbas_synonyms'] ) ? $updated['sbas_synonyms'] : array(),
		)
	);

	SBAS_Puzzle_Storage::bump_version();
	if ( function_exists( 'sbas_purge_frontend_caches' ) ) {
		sbas_purge_frontend_caches();
	}
}
