<?php
/**
 * Plugin Name: HE Maps data sync
 * Description: Admin tools to refresh JSON/CSV for maps and tables from Google Sheets (research centers and academic programs).
 * Version: 1.0.0
 * Author: HE Maps
 * Text Domain: he-maps-data-sync
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'HE_MAPS_DATA_SYNC_VERSION', '1.0.0' );

// ---------------------------------------------------------------------------
// Built-in defaults (used when admin options are empty).
// ---------------------------------------------------------------------------

/** Research centers spreadsheet ID (from the document URL). */
define( 'HE_MAPS_RESEARCH_SPREADSHEET_ID', '1nt5VyG5ULwY4i-EvgmISdxr_pMaBIczZAldcMTWVteI' );

/** Academic programs spreadsheet ID (from the document URL). */
define( 'HE_MAPS_ACADEMIC_SPREADSHEET_ID', '1wRkS1O33CUSgbnKyPlGuRmX2af7jgvWEJ-CDGJIWuCw' );

/** Research centers tab gid from the browser URL (…#gid=642271058). */
define( 'HE_MAPS_RESEARCH_TAB_GID', '642271058' );

// ---------------------------------------------------------------------------
// Settings helpers (read from wp_options with fallback to constants above).
// ---------------------------------------------------------------------------

/**
 * Default Google Sheets URL for research centers (includes tab gid).
 */
function he_maps_default_research_spreadsheet_url() {
	return 'https://docs.google.com/spreadsheets/d/' . HE_MAPS_RESEARCH_SPREADSHEET_ID . '/edit?gid=' . HE_MAPS_RESEARCH_TAB_GID . '#gid=' . HE_MAPS_RESEARCH_TAB_GID;
}

/**
 * Default Google Sheets URL for academic programs (spreadsheet root; tab gids are separate).
 */
function he_maps_default_academic_spreadsheet_url() {
	return 'https://docs.google.com/spreadsheets/d/' . HE_MAPS_ACADEMIC_SPREADSHEET_ID . '/edit';
}

/**
 * Parse spreadsheet id and optional tab gid from a Google Sheets URL or bare id.
 *
 * @return array{id: string, gid: string}|WP_Error
 */
function he_maps_parse_google_sheet_ref( $input ) {
	$input = trim( (string) $input );
	if ( $input === '' ) {
		return new WP_Error( 'empty', __( 'Spreadsheet URL or ID is empty.', 'he-maps-data-sync' ) );
	}

	$id  = '';
	$gid = '';
	if ( preg_match( '#docs\.google\.com/spreadsheets/d/([a-zA-Z0-9-_]+)#', $input, $m ) ) {
		$id = $m[1];
	} elseif ( preg_match( '#^[a-zA-Z0-9-_]{20,}$#', $input ) ) {
		$id = $input;
	} else {
		return new WP_Error( 'url', __( 'Could not read spreadsheet ID from the URL.', 'he-maps-data-sync' ) );
	}

	if ( preg_match( '#[?&#]gid=(\d+)#', $input, $m ) ) {
		$gid = $m[1];
	}

	return array(
		'id'  => $id,
		'gid' => $gid,
	);
}

/**
 * Admin button label for the research centers sync action.
 */
function he_maps_get_research_page_name() {
	$name = (string) get_option( 'he_maps_research_page_name', '' );
	if ( $name !== '' ) {
		return $name;
	}
	return __( 'Update research centers data', 'he-maps-data-sync' );
}

/**
 * Admin button label for the academic programs sync action.
 */
function he_maps_get_academic_page_name() {
	$name = (string) get_option( 'he_maps_academic_page_name', '' );
	if ( $name !== '' ) {
		return $name;
	}
	return __( 'Update academic programs data', 'he-maps-data-sync' );
}

/**
 * Spreadsheet ID used for research centers export.
 */
function he_maps_get_research_spreadsheet_id() {
	$id = (string) get_option( 'he_maps_research_spreadsheet_id', '' );
	return $id !== '' ? $id : HE_MAPS_RESEARCH_SPREADSHEET_ID;
}

/**
 * Spreadsheet ID used for academic programs export.
 */
function he_maps_get_academic_spreadsheet_id() {
	$id = (string) get_option( 'he_maps_academic_spreadsheet_id', '' );
	return $id !== '' ? $id : HE_MAPS_ACADEMIC_SPREADSHEET_ID;
}

/**
 * Tab gid for the research centers sheet tab.
 */
function he_maps_get_research_tab_gid() {
	$gid = (string) get_option( 'he_maps_research_tab_gid', '' );
	return $gid !== '' ? $gid : HE_MAPS_RESEARCH_TAB_GID;
}

/**
 * Full Google Sheets URL shown in admin for research centers.
 */
function he_maps_get_research_spreadsheet_url() {
	$url = (string) get_option( 'he_maps_research_spreadsheet_url', '' );
	return $url !== '' ? $url : he_maps_default_research_spreadsheet_url();
}

/**
 * Full Google Sheets URL shown in admin for academic programs.
 */
function he_maps_get_academic_spreadsheet_url() {
	$url = (string) get_option( 'he_maps_academic_spreadsheet_url', '' );
	return $url !== '' ? $url : he_maps_default_academic_spreadsheet_url();
}

// ---------------------------------------------------------------------------
// Google Sheets fetch and CSV parsing.
// ---------------------------------------------------------------------------

/**
 * Build the public CSV export URL for a spreadsheet tab.
 */
function he_maps_gs_export_csv_url( $spreadsheet_id, $gid ) {
	return sprintf(
		'https://docs.google.com/spreadsheets/d/%s/export?format=csv&gid=%s',
		rawurlencode( $spreadsheet_id ),
		rawurlencode( (string) $gid )
	);
}

/**
 * Absolute path to wp-content/uploads/json_and_csv (output directory for maps data).
 */
function he_maps_json_csv_dir() {
	// Second argument false: skip creating uploads/YYYY/MM; we only need json_and_csv.
	$upload = wp_upload_dir( null, false );
	if ( ! empty( $upload['error'] ) ) {
		return new WP_Error( 'upload_dir', $upload['error'] );
	}
	$dir = trailingslashit( $upload['basedir'] ) . 'json_and_csv';
	return $dir;
}

/**
 * Ensure uploads/json_and_csv exists.
 */
function he_maps_ensure_json_csv_dir() {
	$dir = he_maps_json_csv_dir();
	if ( is_wp_error( $dir ) ) {
		return $dir;
	}
	if ( ! wp_mkdir_p( $dir ) ) {
		return new WP_Error( 'mkdir', __( 'Could not create json_and_csv directory under uploads.', 'he-maps-data-sync' ) );
	}
	return $dir;
}

/**
 * Fetch CSV body from a published / link-shared Google Sheet tab.
 *
 * @return string|WP_Error
 */
function he_maps_fetch_google_sheet_csv( $spreadsheet_id, $gid ) {
	$url  = he_maps_gs_export_csv_url( $spreadsheet_id, $gid );
	$args = array(
		'timeout' => 90,
		'redirection' => 5,
	);
	$res  = wp_remote_get( $url, $args );
	if ( is_wp_error( $res ) ) {
		return $res;
	}
	$code = wp_remote_retrieve_response_code( $res );
	$body = wp_remote_retrieve_body( $res );
	if ( $code !== 200 || $body === '' ) {
		return new WP_Error(
			'http',
			sprintf(
				/* translators: 1: HTTP status, 2: snippet of body */
				__( 'Google Sheets export failed (HTTP %1$s). If the sheet is private, set sharing to “Anyone with the link can view” or use a service account. Body starts with: %2$s', 'he-maps-data-sync' ),
				(string) $code,
				function_exists( 'mb_substr' ) ? mb_substr( $body, 0, 200 ) : substr( $body, 0, 200 )
			)
		);
	}
	// A private sheet often returns an HTML sign-in page instead of CSV.
	if ( stripos( $body, '<html' ) !== false && stripos( $body, 'Sign in' ) !== false ) {
		return new WP_Error( 'auth', __( 'Received an HTML sign-in page. The spreadsheet must be readable without Google login (e.g. “Anyone with the link can view”).', 'he-maps-data-sync' ) );
	}
	return $body;
}

/**
 * Parse CSV string into [ headers, rows ] where each row is a list of strings aligned to headers.
 *
 * @return array{0: string[], 1: array<int, array<string, string>>}|WP_Error
 */
function he_maps_parse_csv_string( $csv_string ) {
	// Strip UTF-8 BOM if present.
	if ( strncmp( $csv_string, "\xEF\xBB\xBF", 3 ) === 0 ) {
		$csv_string = substr( $csv_string, 3 );
	}
	$handle = fopen( 'php://memory', 'r+b' );
	if ( ! $handle ) {
		return new WP_Error( 'memory', __( 'Could not open memory stream for CSV.', 'he-maps-data-sync' ) );
	}
	fwrite( $handle, $csv_string );
	rewind( $handle );

	$headers = fgetcsv( $handle );
	if ( $headers === false ) {
		fclose( $handle );
		return new WP_Error( 'csv', __( 'Empty CSV.', 'he-maps-data-sync' ) );
	}
	$headers = array_map( 'trim', $headers );
	$rows_out = array();
	while ( ( $row = fgetcsv( $handle ) ) !== false ) {
		$assoc = array();
		foreach ( $headers as $i => $key ) {
			$assoc[ $key ] = isset( $row[ $i ] ) ? (string) $row[ $i ] : '';
		}
		$rows_out[] = $assoc;
	}
	fclose( $handle );
	return array( $headers, $rows_out );
}

// ---------------------------------------------------------------------------
// Data transformation (ported from Python scripts in maps_he_centers/).
// ---------------------------------------------------------------------------

/**
 * Research centers: build JSON objects from the "JS array of objects" column.
 *
 * Logic mirrors maps_he_centers/to_json.py.
 *
 * @param array<int, array<string, string>> $rows
 * @return array<int, array<string, mixed>>|WP_Error
 */
function he_maps_research_parse_js_objects_column( $rows ) {
	$col = 'JS array of objects';
	$out = array();
	$pattern = '/(\w+)\s*:\s*(\'(?:\\\\\'|[^\'])*\'|[-\d.]+)/u';

	foreach ( $rows as $idx => $assoc ) {
		if ( ! isset( $assoc[ $col ] ) ) {
			continue;
		}
		$raw = trim( (string) $assoc[ $col ] );
		if ( $raw === '' ) {
			continue;
		}
		$row = $raw;
		$row = rtrim( $row, ',' );
		if ( strlen( $row ) >= 2 && $row[0] === '{' && substr( $row, -1 ) === '}' ) {
			$row = substr( $row, 1, -1 );
		}
		if ( ! preg_match_all( $pattern, $row, $m, PREG_SET_ORDER ) ) {
			return new WP_Error( 'parse_js', sprintf( __( 'Could not parse JS object at data row %d.', 'he-maps-data-sync' ), $idx + 2 ) );
		}
		$d = array();
		foreach ( $m as $match ) {
			$key = $match[1];
			$val = $match[2];
			if ( strlen( $val ) >= 2 && $val[0] === "'" && substr( $val, -1 ) === "'" ) {
				$val = substr( $val, 1, -1 );
			} else {
				if ( is_numeric( $val ) ) {
					$val = (float) $val;
				}
			}
			$d[ $key ] = $val;
		}
		$out[] = $d;
	}
	if ( $out === array() ) {
		return new WP_Error( 'no_rows', __( 'No rows found in column “JS array of objects”.', 'he-maps-data-sync' ) );
	}
	return $out;
}

/**
 * Academic: parse one JS-like object cell from the Universities sheet.
 *
 * Logic mirrors maps_he_centers/Academ programs/to_json.py.
 *
 * @return array{name: string, lat: string, lon: string, description: string}|WP_Error
 */
function he_maps_academic_parse_row( $row_text ) {
	$text = trim( (string) $row_text );
	if ( $text === '' || $text[0] !== '{' ) {
		return new WP_Error( 'bad_row', __( 'Row must start with “{”.', 'he-maps-data-sync' ) );
	}

	$find_field_start = static function ( $t, $field_name ) {
		$marker = $field_name . ':';
		$pos     = strpos( $t, $marker );
		if ( $pos === false ) {
			return new WP_Error( 'field', sprintf( __( 'Field “%s” not found.', 'he-maps-data-sync' ), $field_name ) );
		}
		return $pos + strlen( $marker );
	};

	$extract_between = static function ( $text, $field_name, $next_field_name ) use ( $find_field_start ) {
		$start_res = $find_field_start( $text, $field_name );
		if ( is_wp_error( $start_res ) ) {
			return $start_res;
		}
		$start = (int) $start_res;
		$tail  = ltrim( substr( $text, $start ) );
		$abs_start = strlen( $text ) - strlen( $tail );
		if ( $tail === '' ) {
			return new WP_Error( 'empty', sprintf( __( 'Empty value for field “%s”.', 'he-maps-data-sync' ), $field_name ) );
		}

		if ( $tail[0] === "'" ) {
			$quote_open = $abs_start;
			if ( $next_field_name !== null ) {
				$next_marker = ', ' . $next_field_name . ':';
				$next_pos    = strpos( $text, $next_marker, $quote_open + 1 );
				if ( $next_pos === false ) {
					return new WP_Error( 'next', sprintf( __( 'Delimiter before field “%s” not found.', 'he-maps-data-sync' ), $next_field_name ) );
				}
				$value_part  = substr( $text, $quote_open + 1, $next_pos - ( $quote_open + 1 ) );
				$quote_close = strrpos( $value_part, "'" );
				if ( $quote_close === false ) {
					return new WP_Error( 'quote', sprintf( __( 'Closing quote for field “%s” not found.', 'he-maps-data-sync' ), $field_name ) );
				}
				$value = substr( $value_part, 0, $quote_close );
				return array( $value, $next_pos + 2 );
			}
			$stripped = rtrim( rtrim( rtrim( $text ), ',' ), ' ' );
			if ( substr( $stripped, -1 ) !== '}' ) {
				return new WP_Error( 'brace', __( 'String must end with “}”.', 'he-maps-data-sync' ) );
			}
			$body = rtrim( substr( $stripped, 0, -1 ) );
			if ( $body === '' || substr( $body, -1 ) !== "'" ) {
				return new WP_Error( 'quote2', sprintf( __( 'Closing quote for field “%s” not found (last field).', 'he-maps-data-sync' ), $field_name ) );
			}
			$value = substr( $body, $quote_open + 1, -1 );
			return array( $value, strlen( $text ) );
		}

		if ( $next_field_name !== null ) {
			$next_marker = ', ' . $next_field_name . ':';
			$next_pos    = strpos( $text, $next_marker, $abs_start );
			if ( $next_pos === false ) {
				return new WP_Error( 'next2', sprintf( __( 'Delimiter before field “%s” not found.', 'he-maps-data-sync' ), $next_field_name ) );
			}
			$value = trim( substr( $text, $abs_start, $next_pos - $abs_start ) );
			return array( $value, $next_pos + 2 );
		}
		$stripped = rtrim( rtrim( rtrim( $text ), ',' ), ' ' );
		if ( substr( $stripped, -1 ) !== '}' ) {
			return new WP_Error( 'brace2', __( 'String must end with “}”.', 'he-maps-data-sync' ) );
		}
		$value = trim( substr( $stripped, $abs_start, strlen( $stripped ) - 1 - $abs_start ) );
		return array( $value, strlen( $text ) );
	};

	$name_raw = $extract_between( $text, 'name', 'lat' );
	if ( is_wp_error( $name_raw ) ) {
		return $name_raw;
	}
	$lat_raw = $extract_between( $text, 'lat', 'lon' );
	if ( is_wp_error( $lat_raw ) ) {
		return $lat_raw;
	}
	$lon_raw = $extract_between( $text, 'lon', 'description' );
	if ( is_wp_error( $lon_raw ) ) {
		return $lon_raw;
	}
	$desc_raw = $extract_between( $text, 'description', null );
	if ( is_wp_error( $desc_raw ) ) {
		return $desc_raw;
	}

	$clean_js = static function ( $s ) {
		return str_replace(
			array( '\\n', '\\r', '\\t', "\\'", '\\\\' ),
			array( "\n", "\r", "\t", "'", '\\' ),
			$s
		);
	};

	$name = $clean_js( $name_raw[0] );
	$description = $clean_js( $desc_raw[0] );
	$lat_s = str_replace( ',', '.', trim( $lat_raw[0] ) );
	$lon_s = str_replace( ',', '.', trim( $lon_raw[0] ) );

	if ( ! is_numeric( $lat_s ) || ! is_numeric( $lon_s ) ) {
		return new WP_Error( 'num', __( 'lat/lon must be numeric.', 'he-maps-data-sync' ) );
	}

	return array(
		'name'        => $name,
		'lat'         => $lat_s,
		'lon'         => $lon_s,
		'description' => $description,
	);
}

/**
 * Serialize academic map markers to JSON text.
 *
 * lat/lon are written as unquoted numbers to match the Python exporter output.
 *
 * @param array<int, array<string, string>> $items
 */
function he_maps_academic_to_json_text( $items ) {
	$decimal_to_json = static function ( $value ) {
		$s = (string) $value;
		if ( strpos( $s, '.' ) !== false ) {
			$s = rtrim( rtrim( $s, '0' ), '.' );
		}
		if ( $s === '-0' ) {
			$s = '0';
		}
		return $s;
	};

	$to_json = static function ( $value, $level = 0 ) use ( &$to_json, $decimal_to_json ) {
		$indent = '  ';
		$cur     = str_repeat( $indent, $level );
		$nxt     = str_repeat( $indent, $level + 1 );

		if ( is_string( $value ) && preg_match( '/^-?\d+([.,]\d+)?$/', $value ) ) {
			$norm = str_replace( ',', '.', $value );
			return $decimal_to_json( $norm );
		}
		if ( is_string( $value ) ) {
			return wp_json_encode( $value, JSON_UNESCAPED_UNICODE );
		}
		if ( is_bool( $value ) ) {
			return $value ? 'true' : 'false';
		}
		if ( $value === null ) {
			return 'null';
		}
		if ( is_array( $value ) && array_keys( $value ) === range( 0, count( $value ) - 1 ) ) {
			if ( $value === array() ) {
				return '[]';
			}
			$items = array();
			foreach ( $value as $item ) {
				$items[] = $nxt . $to_json( $item, $level + 1 );
			}
			return "[\n" . implode( ",\n", $items ) . "\n{$cur}]";
		}
		if ( is_array( $value ) ) {
			if ( $value === array() ) {
				return '{}';
			}
			$items = array();
			foreach ( $value as $k => $val ) {
				$items[] = $nxt . wp_json_encode( (string) $k, JSON_UNESCAPED_UNICODE ) . ': ' . $to_json( $val, $level + 1 );
			}
			return "{\n" . implode( ",\n", $items ) . "\n{$cur}}";
		}
		return wp_json_encode( $value, JSON_UNESCAPED_UNICODE );
	};

	$list = array();
	foreach ( $items as $obj ) {
		$list[] = array(
			'name'        => $obj['name'],
			'lat'         => $obj['lat'],
			'lon'         => $obj['lon'],
			'description' => $obj['description'],
		);
	}
	return $to_json( $list ) . "\n";
}

// ---------------------------------------------------------------------------
// Sync jobs (fetch sheet → transform → write files).
// ---------------------------------------------------------------------------

/**
 * Sync research centers: writes he_research_centers.json and he_research_centers.csv.
 *
 * @return true|WP_Error
 */
function he_maps_sync_research_centers() {
	$dir = he_maps_ensure_json_csv_dir();
	if ( is_wp_error( $dir ) ) {
		return $dir;
	}

	$csv_body = he_maps_fetch_google_sheet_csv( he_maps_get_research_spreadsheet_id(), he_maps_get_research_tab_gid() );
	if ( is_wp_error( $csv_body ) ) {
		return $csv_body;
	}

	$parsed = he_maps_parse_csv_string( $csv_body );
	if ( is_wp_error( $parsed ) ) {
		return $parsed;
	}
	list( $headers, $rows ) = $parsed;

	$needed = array( 'N', 'Research center', 'Host organization', 'Country', 'Website', 'Focus areas' );
	foreach ( $needed as $h ) {
		if ( ! in_array( $h, $headers, true ) ) {
			return new WP_Error( 'headers', sprintf( __( 'Missing CSV column: %s', 'he-maps-data-sync' ), $h ) );
		}
	}

	$lines = array();
	$lines[] = implode( ',', array_map( 'he_maps_csv_escape_field', $needed ) );
	foreach ( $rows as $assoc ) {
		$line = array();
		foreach ( $needed as $h ) {
			$line[] = he_maps_csv_escape_field( isset( $assoc[ $h ] ) ? $assoc[ $h ] : '' );
		}
		$lines[] = implode( ',', $line );
	}
	$csv_out = implode( "\n", $lines ) . "\n";
	$csv_path = trailingslashit( $dir ) . 'he_research_centers.csv';
	if ( file_put_contents( $csv_path, $csv_out ) === false ) {
		return new WP_Error( 'write', __( 'Could not write he_research_centers.csv', 'he-maps-data-sync' ) );
	}

	$objects = he_maps_research_parse_js_objects_column( $rows );
	if ( is_wp_error( $objects ) ) {
		return $objects;
	}
	$json_path = trailingslashit( $dir ) . 'he_research_centers.json';
	$json      = wp_json_encode( $objects, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE );
	if ( $json === false || file_put_contents( $json_path, $json . "\n" ) === false ) {
		return new WP_Error( 'write_json', __( 'Could not write he_research_centers.json', 'he-maps-data-sync' ) );
	}

	return true;
}

/**
 * Escape one CSV field (RFC-style with quotes when needed).
 */
function he_maps_csv_escape_field( $value ) {
	$value = (string) $value;
	if ( strpos( $value, '"' ) !== false ) {
		$value = str_replace( '"', '""', $value );
	}
	if ( preg_match( '/[",\r\n]/', $value ) ) {
		return '"' . $value . '"';
	}
	return $value;
}

/**
 * Sync academic programs: writes he_academic.json and he_academic.csv.
 *
 * @return true|WP_Error
 */
function he_maps_sync_academic_programs() {
	$dir = he_maps_ensure_json_csv_dir();
	if ( is_wp_error( $dir ) ) {
		return $dir;
	}

	$univ_gid = get_option( 'he_maps_academic_universities_gid', '' );
	$prog_gid = get_option( 'he_maps_academic_programs_gid', '' );
	if ( $univ_gid === '' || $prog_gid === '' ) {
		return new WP_Error(
			'options',
			__( 'Set both GIDs on this page: open each tab in Google Sheets and copy the number after “gid=” from the address bar (Universities and Programs).', 'he-maps-data-sync' )
		);
	}

	$academic_id = he_maps_get_academic_spreadsheet_id();
	$univ_csv    = he_maps_fetch_google_sheet_csv( $academic_id, $univ_gid );
	if ( is_wp_error( $univ_csv ) ) {
		return $univ_csv;
	}
	$prog_csv = he_maps_fetch_google_sheet_csv( $academic_id, $prog_gid );
	if ( is_wp_error( $prog_csv ) ) {
		return $prog_csv;
	}

	$parsed_u = he_maps_parse_csv_string( $univ_csv );
	if ( is_wp_error( $parsed_u ) ) {
		return $parsed_u;
	}
	list( $headers_u, $rows_u ) = $parsed_u;

	$col = 'JS array of objects';
	if ( ! in_array( $col, $headers_u, true ) ) {
		return new WP_Error( 'col', sprintf( __( 'Universities sheet: column “%s” not found.', 'he-maps-data-sync' ), $col ) );
	}

	$results = array();
	foreach ( $rows_u as $assoc ) {
		if ( ! isset( $assoc[ $col ] ) ) {
			continue;
		}
		$cell = trim( (string) $assoc[ $col ] );
		if ( $cell === '' ) {
			continue;
		}
		$p = he_maps_academic_parse_row( $cell );
		if ( is_wp_error( $p ) ) {
			return $p;
		}
		$results[] = $p;
	}
	if ( $results === array() ) {
		return new WP_Error( 'no_univ', __( 'No parsed rows from Universities “JS array of objects”.', 'he-maps-data-sync' ) );
	}

	$json_path = trailingslashit( $dir ) . 'he_academic.json';
	$json_text = he_maps_academic_to_json_text( $results );
	if ( file_put_contents( $json_path, $json_text ) === false ) {
		return new WP_Error( 'write_json', __( 'Could not write he_academic.json', 'he-maps-data-sync' ) );
	}

	$parsed_p = he_maps_parse_csv_string( $prog_csv );
	if ( is_wp_error( $parsed_p ) ) {
		return $parsed_p;
	}
	list( $headers_p, $rows_p ) = $parsed_p;

	$needed = array( 'Program', 'University', 'Country', 'Website', 'Level', 'Description' );
	foreach ( $needed as $h ) {
		if ( ! in_array( $h, $headers_p, true ) ) {
			return new WP_Error( 'headers', sprintf( __( 'Programs sheet: missing column %s', 'he-maps-data-sync' ), $h ) );
		}
	}
	$lines = array();
	$lines[] = implode( ',', array_map( 'he_maps_csv_escape_field', $needed ) );
	foreach ( $rows_p as $assoc ) {
		$line = array();
		foreach ( $needed as $h ) {
			$line[] = he_maps_csv_escape_field( isset( $assoc[ $h ] ) ? $assoc[ $h ] : '' );
		}
		$lines[] = implode( ',', $line );
	}
	$csv_out = implode( "\n", $lines ) . "\n";
	$csv_path = trailingslashit( $dir ) . 'he_academic.csv';
	if ( file_put_contents( $csv_path, $csv_out ) === false ) {
		return new WP_Error( 'write', __( 'Could not write he_academic.csv', 'he-maps-data-sync' ) );
	}

	return true;
}

// ---------------------------------------------------------------------------
// WordPress admin UI (Tools → HE maps data).
// ---------------------------------------------------------------------------

add_action(
	'admin_menu',
	static function () {
		add_management_page(
			__( 'HE maps data', 'he-maps-data-sync' ),
			__( 'HE maps data', 'he-maps-data-sync' ),
			'manage_options',
			'he-maps-data-sync',
			'he_maps_data_sync_render_page'
		);
	}
);

/**
 * Render the plugin admin page: settings form and manual sync buttons.
 */
function he_maps_data_sync_render_page() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}

	// Persist button labels, spreadsheet URLs, and tab gids from the settings form.
	if ( isset( $_POST['he_maps_save_settings'] ) && check_admin_referer( 'he_maps_save_settings' ) ) {
		$research_name = isset( $_POST['he_maps_research_page_name'] ) ? sanitize_text_field( wp_unslash( $_POST['he_maps_research_page_name'] ) ) : '';
		$academic_name = isset( $_POST['he_maps_academic_page_name'] ) ? sanitize_text_field( wp_unslash( $_POST['he_maps_academic_page_name'] ) ) : '';
		update_option( 'he_maps_research_page_name', $research_name );
		update_option( 'he_maps_academic_page_name', $academic_name );

		$research_url = isset( $_POST['he_maps_research_spreadsheet_url'] ) ? esc_url_raw( trim( wp_unslash( $_POST['he_maps_research_spreadsheet_url'] ) ) ) : '';
		$academic_url = isset( $_POST['he_maps_academic_spreadsheet_url'] ) ? esc_url_raw( trim( wp_unslash( $_POST['he_maps_academic_spreadsheet_url'] ) ) ) : '';

		$settings_error = false;
		if ( $research_url !== '' ) {
			$parsed = he_maps_parse_google_sheet_ref( $research_url );
			if ( is_wp_error( $parsed ) ) {
				echo '<div class="notice notice-error"><p>' . esc_html__( 'Research spreadsheet:', 'he-maps-data-sync' ) . ' ' . esc_html( $parsed->get_error_message() ) . '</p></div>';
				$settings_error = true;
			} else {
				update_option( 'he_maps_research_spreadsheet_url', $research_url );
				update_option( 'he_maps_research_spreadsheet_id', $parsed['id'] );
				if ( $parsed['gid'] !== '' ) {
					update_option( 'he_maps_research_tab_gid', $parsed['gid'] );
				}
			}
		}

		if ( $academic_url !== '' ) {
			$parsed = he_maps_parse_google_sheet_ref( $academic_url );
			if ( is_wp_error( $parsed ) ) {
				echo '<div class="notice notice-error"><p>' . esc_html__( 'Academic spreadsheet:', 'he-maps-data-sync' ) . ' ' . esc_html( $parsed->get_error_message() ) . '</p></div>';
				$settings_error = true;
			} else {
				update_option( 'he_maps_academic_spreadsheet_url', $academic_url );
				update_option( 'he_maps_academic_spreadsheet_id', $parsed['id'] );
			}
		}

		$u = isset( $_POST['he_maps_univ_gid'] ) ? preg_replace( '/\D/', '', (string) wp_unslash( $_POST['he_maps_univ_gid'] ) ) : '';
		$p = isset( $_POST['he_maps_prog_gid'] ) ? preg_replace( '/\D/', '', (string) wp_unslash( $_POST['he_maps_prog_gid'] ) ) : '';
		update_option( 'he_maps_academic_universities_gid', $u );
		update_option( 'he_maps_academic_programs_gid', $p );

		$research_gid = isset( $_POST['he_maps_research_gid'] ) ? preg_replace( '/\D/', '', (string) wp_unslash( $_POST['he_maps_research_gid'] ) ) : '';
		if ( $research_gid !== '' ) {
			update_option( 'he_maps_research_tab_gid', $research_gid );
		}

		if ( ! $settings_error ) {
			echo '<div class="notice notice-success"><p>' . esc_html__( 'Saved settings.', 'he-maps-data-sync' ) . '</p></div>';
		}
	}

	$research_page_name = he_maps_get_research_page_name();
	$academic_page_name = he_maps_get_academic_page_name();
	$research_url       = he_maps_get_research_spreadsheet_url();
	$academic_url       = he_maps_get_academic_spreadsheet_url();
	$research_gid       = he_maps_get_research_tab_gid();
	$univ_gid           = (string) get_option( 'he_maps_academic_universities_gid', '' );
	$prog_gid           = (string) get_option( 'he_maps_academic_programs_gid', '' );

	// Run a one-off sync when an admin clicks an update button.
	if ( isset( $_POST['he_maps_action'] ) && check_admin_referer( 'he_maps_sync' ) ) {
		$action = sanitize_text_field( wp_unslash( $_POST['he_maps_action'] ) );
		if ( $action === 'research' ) {
			$r = he_maps_sync_research_centers();
			if ( is_wp_error( $r ) ) {
				echo '<div class="notice notice-error"><p>' . esc_html( $r->get_error_message() ) . '</p></div>';
			} else {
				echo '<div class="notice notice-success"><p>' . esc_html__( 'Updated research centers: he_research_centers.json and he_research_centers.csv', 'he-maps-data-sync' ) . '</p></div>';
			}
		} elseif ( $action === 'academic' ) {
			$r = he_maps_sync_academic_programs();
			if ( is_wp_error( $r ) ) {
				echo '<div class="notice notice-error"><p>' . esc_html( $r->get_error_message() ) . '</p></div>';
			} else {
				echo '<div class="notice notice-success"><p>' . esc_html__( 'Updated academic programs: he_academic.json and he_academic.csv', 'he-maps-data-sync' ) . '</p></div>';
			}
		}
	}

	$dir = he_maps_json_csv_dir();
	$dir_disp = is_wp_error( $dir ) ? $dir->get_error_message() : $dir;

	?>
	<div class="wrap">
		<h1><?php esc_html_e( 'HE maps data (Google Sheets → uploads)', 'he-maps-data-sync' ); ?></h1>
		<p><?php esc_html_e( 'Files are written to:', 'he-maps-data-sync' ); ?> <code><?php echo esc_html( (string) $dir_disp ); ?></code></p>
		<p><?php esc_html_e( 'Spreadsheets must be readable without logging in (e.g. “Anyone with the link can view”). Export uses the public CSV URL.', 'he-maps-data-sync' ); ?></p>

		<h2 class="title"><?php esc_html_e( 'Settings', 'he-maps-data-sync' ); ?></h2>
		<p><?php esc_html_e( 'Button labels, Google Sheets links, and tab GIDs. For academic data, open each tab (Universities, Programs) and copy gid from the URL (#gid=…). Save before running updates.', 'he-maps-data-sync' ); ?></p>
		<form method="post">
			<?php wp_nonce_field( 'he_maps_save_settings' ); ?>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><label for="he_maps_research_page_name"><?php esc_html_e( 'Research centers button label', 'he-maps-data-sync' ); ?></label></th>
					<td><input name="he_maps_research_page_name" id="he_maps_research_page_name" type="text" class="large-text" value="<?php echo esc_attr( $research_page_name ); ?>" /></td>
				</tr>
				<tr>
					<th scope="row"><label for="he_maps_academic_page_name"><?php esc_html_e( 'Academic programs button label', 'he-maps-data-sync' ); ?></label></th>
					<td><input name="he_maps_academic_page_name" id="he_maps_academic_page_name" type="text" class="large-text" value="<?php echo esc_attr( $academic_page_name ); ?>" /></td>
				</tr>
				<tr>
					<th scope="row"><label for="he_maps_research_spreadsheet_url"><?php esc_html_e( 'Research centers spreadsheet URL', 'he-maps-data-sync' ); ?></label></th>
					<td>
						<input name="he_maps_research_spreadsheet_url" id="he_maps_research_spreadsheet_url" type="url" class="large-text code" value="<?php echo esc_attr( $research_url ); ?>" />
						<p class="description"><?php esc_html_e( 'Paste the full Google Sheets link. If the URL contains gid=…, the research tab gid is taken from it.', 'he-maps-data-sync' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="he_maps_research_gid"><?php esc_html_e( 'Research centers tab gid', 'he-maps-data-sync' ); ?></label></th>
					<td><input name="he_maps_research_gid" id="he_maps_research_gid" type="text" class="regular-text" value="<?php echo esc_attr( $research_gid ); ?>" /></td>
				</tr>
				<tr>
					<th scope="row"><label for="he_maps_academic_spreadsheet_url"><?php esc_html_e( 'Academic programs spreadsheet URL', 'he-maps-data-sync' ); ?></label></th>
					<td><input name="he_maps_academic_spreadsheet_url" id="he_maps_academic_spreadsheet_url" type="url" class="large-text code" value="<?php echo esc_attr( $academic_url ); ?>" /></td>
				</tr>
				<tr>
					<th scope="row"><label for="he_maps_univ_gid"><?php esc_html_e( 'Universities tab gid', 'he-maps-data-sync' ); ?></label></th>
					<td><input name="he_maps_univ_gid" id="he_maps_univ_gid" type="text" class="regular-text" value="<?php echo esc_attr( $univ_gid ); ?>" /></td>
				</tr>
				<tr>
					<th scope="row"><label for="he_maps_prog_gid"><?php esc_html_e( 'Programs tab gid', 'he-maps-data-sync' ); ?></label></th>
					<td><input name="he_maps_prog_gid" id="he_maps_prog_gid" type="text" class="regular-text" value="<?php echo esc_attr( $prog_gid ); ?>" /></td>
				</tr>
			</table>
			<?php submit_button( __( 'Save settings', 'he-maps-data-sync' ), 'secondary', 'he_maps_save_settings', false ); ?>
		</form>

		<hr />

		<h2 class="title"><?php esc_html_e( 'Update from Google Sheets', 'he-maps-data-sync' ); ?></h2>
		<form method="post" style="margin-bottom:1em;">
			<?php wp_nonce_field( 'he_maps_sync' ); ?>
			<input type="hidden" name="he_maps_action" value="research" />
			<?php
			submit_button(
				$research_page_name,
				'primary large',
				'he_maps_sync_research',
				false
			);
			?>
		</form>
		<form method="post">
			<?php wp_nonce_field( 'he_maps_sync' ); ?>
			<input type="hidden" name="he_maps_action" value="academic" />
			<?php
			submit_button(
				$academic_page_name,
				'primary large',
				'he_maps_sync_academic',
				false
			);
			?>
		</form>
	</div>
	<?php
}
