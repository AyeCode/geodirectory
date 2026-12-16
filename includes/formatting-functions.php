<?php
/**
 * GeoDirectory Formatting
 *
 * Functions for formatting data.
 *
 * @author 		AyeCode
 * @category 	Core
 * @package 	GeoDirectory/Functions
 * @version     2.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly
}


/**
 * Clean variables using sanitize_text_field. Arrays are cleaned recursively.
 * Non-scalar values are ignored.
 * @param string|array $var
 * @return string|array
 */
function geodir_clean( $var ) {
	if ( is_array( $var ) ) {
		return array_map( 'geodir_clean', $var );
	} else {
		return is_scalar( $var ) ? geodir_sanitize_text_field( $var ) : $var;
	}
}

/**
 * Neutralize shortcodes and block delimiters in visitor supplied content.
 *
 * @since 2.8.209
 *
 * @param string $content The content.
 * @return string The text with shortcode brackets encoded.
 */
function geodir_neutralize_untrusted_content( $content ) {
	if ( ! is_string( $content ) || $content === '' ) {
		return $content;
	}

	// Strip block delimiters.
	if ( strpos( $content, '<!--' ) !== false ) {
		$content = preg_replace( '/<!--\s*\/?wp:.*?-->/s', '', $content );
	}

	// Encode square brackets so shortcodes can't be executed.
	return geodir_encode_shortcode_brackets( $content );
}

/**
 * Encode square brackets so the text can never be parsed as shortcodes.
 *
 * Brackets are encoded as hex entities (&#x5B; / &#x5D;) instead of &#91; / &#93;.
 * WordPress uses &#91; / &#93; as internal placeholders in do_shortcode() and
 * unescape_invalid_shortcodes() turns them back into [ ] at the end of every
 * do_shortcode() call. When review text is rendered inside a shortcode (e.g.
 * [gd_single_tabs] / [gd_single_reviews] within the single page template) the
 * decimal entities are converted back to brackets, and the following
 * do_shortcode() on the_content then executes them. Hex entities are left
 * untouched by the shortcode API and by entity normalization.
 *
 * @since 2.8.209
 *
 * @param string $content The content.
 * @return string The content with square brackets encoded.
 */
function geodir_encode_shortcode_brackets( $content ) {
	if ( ! is_string( $content ) || $content === '' ) {
		return $content;
	}

	// Decimal bracket entities already present in the text would also be decoded by do_shortcode().
	if ( strpos( $content, '&#' ) !== false ) {
		$content = preg_replace( array( '/&#0*91;/', '/&#0*93;/' ), array( '&#x5B;', '&#x5D;' ), $content );
	}

	if ( strpos( $content, '[' ) !== false || strpos( $content, ']' ) !== false ) {
		$content = str_replace( array( '[', ']' ), array( '&#x5B;', '&#x5D;' ), $content );
	}

	return $content;
}

/**
 * Decode square brackets encoded by geodir_encode_shortcode_brackets().
 *
 * For output that is never parsed for shortcodes (e.g. REST API JSON), so it
 * returns the text as entered.
 *
 * @since 2.8.212
 *
 * @param string $content The content.
 * @return string The content with square brackets decoded.
 */
function geodir_decode_shortcode_brackets( $content ) {
	if ( ! is_string( $content ) || $content === '' || strpos( $content, '&#' ) === false ) {
		return $content;
	}

	return preg_replace( array( '/&#(?:[xX]0*5[bB]|0*91);/', '/&#(?:[xX]0*5[dD]|0*93);/' ), array( '[', ']' ), $content );
}

/**
 * Sanitize the address HTML built from the address template.
 *
 * @since 2.8.209
 *
 * @param string $html The address HTML.
 * @return string Sanitized address HTML.
 */
function geodir_kses_address( $html ) {
	if ( ! is_string( $html ) || $html === '' ) {
		return $html;
	}

	static $allowed_html = null;

	if ( null === $allowed_html ) {
		$allowed_html = wp_kses_allowed_html( 'post' );

		foreach ( $allowed_html as $tag => $attributes ) {
			if ( ! is_array( $attributes ) ) {
				$attributes = array();
			}

			$attributes['itemprop']  = true;
			$attributes['itemscope'] = true;
			$attributes['itemtype']  = true;

			$allowed_html[ $tag ] = $attributes;
		}

		/**
		 * Filter the HTML tags & attributes allowed in the address output.
		 *
		 * @since 2.8.209
		 *
		 * @param array $allowed_html Allowed HTML.
		 */
		$allowed_html = apply_filters( 'geodir_kses_address_allowed_html', $allowed_html );
	}

	return wp_kses( $html, $allowed_html );
}

/**
 * Emulate the WP native sanitize_text_field function in a %%variable%% safe way.
 *
 * @see   https://core.trac.wordpress.org/browser/trunk/src/wp-includes/formatting.php for the original
 *
 * Sanitize a string from user input or from the db.
 *
 * - Check for invalid UTF-8,
 * - Convert single < characters to entity,
 * - Strip all tags,
 * - Remove line breaks, tabs and extra white space,
 * - Strip octets - BUT DO NOT REMOVE (part of) VARIABLES WHICH WILL BE REPLACED.
 *
 * @static
 *
 * @since 2.0.0
 *
 * @param string $value String value to sanitize.
 *
 * @return string
 */
function geodir_sanitize_text_field( $value ) {
	$filtered = wp_check_invalid_utf8( $value );

	if ( strpos( $filtered, '<' ) !== false ) {
		$filtered = wp_pre_kses_less_than( $filtered );
		// This will strip extra whitespace for us.
		$filtered = wp_strip_all_tags( $filtered, true );
	} else {
		$filtered = trim( preg_replace( '`[\r\n\t ]+`', ' ', $filtered ) );
	}

	// Escape JS attributes.
	if ( strpos( $filtered, '&' ) !== false ) {
		$filtered = geodir_esc_js_attrs( $filtered );
	}

	$found = false;

	while ( preg_match( '`[^%](%[a-f0-9]{2})`i', $filtered, $match ) ) {
		$filtered = str_replace( $match[1], '', $filtered );
		$found    = true;
	}

	unset( $match );

	if ( $found ) {
		// Strip out the whitespace that may now exist after removing the octets.
		$filtered = trim( preg_replace( '` +`', ' ', $filtered ) );
	}

	/**
	 * Filter a sanitized text field string.
	 *
	 * @since WP 2.9.0
	 *
	 * @param string $filtered The sanitized string.
	 * @param string $str      The string prior to being sanitized.
	 */

	return apply_filters( 'sanitize_text_field', $filtered, $value );
}

/**
 * Clean variables.
 *
 * This function is used to create posttype, posts, taxonomy and terms slug.
 *
 * @since   1.0.0
 * @package GeoDirectory
 *
 * @param string $string The variable to clean.
 *
 * @return string Cleaned variable.
 */
function geodir_clean_slug( $string ) {

	$string = trim( strip_tags( stripslashes( $string ) ) );
	$string = str_replace( " ", "-", $string ); // Replaces all spaces with hyphens.
	$string = preg_replace( '/[^A-Za-z0-9\-\_]/', '', $string ); // Removes special chars.
	$string = preg_replace( '/-+/', '-', $string ); // Replaces multiple hyphens with single one.

	return $string;
}

/**
 * Sanitize a string destined to be a tooltip.
 *
 * @since 2.0.0 Tooltips are encoded with htmlspecialchars to prevent XSS. Should not be used in conjunction with esc_attr()
 * @param string $var
 * @return string
 */
function geodir_sanitize_tooltip( $var ) {
	return htmlspecialchars( wp_kses( html_entity_decode( $var ), array(
		'br'     => array(),
		'em'     => array(),
		'strong' => array(),
		'small'  => array(),
		'span'   => array(),
		'ul'     => array(),
		'li'     => array(),
		'ol'     => array(),
		'p'      => array(),
	) ) );
}

/**
 * Return the formatted date.
 *
 * Return a formatted date from a date/time string according to WordPress date format. $date must be in format : 'Y-m-d
 * H:i:s'.
 *
 * @since   1.0.0
 * @package GeoDirectory
 *
 * @param string $date must be in format: 'Y-m-d H:i:s'.
 *
 * @return bool|int|string the formatted date.
 */
function geodir_get_formated_date( $date ) {
	return mysql2date( get_option( 'date_format' ), $date );
}

/**
 * Return the formatted time.
 *
 * Return a formatted time from a date/time string according to WordPress time format. $time must be in format : 'Y-m-d
 * H:i:s'.
 *
 * @since   1.0.0
 * @package GeoDirectory
 *
 * @param string $time must be in format: 'Y-m-d H:i:s'.
 *
 * @return bool|int|string the formatted time.
 */
function geodir_get_formated_time( $time ) {
	return mysql2date( get_option( 'time_format' ), $time, $translate = true );
}

/**
 * GeoDirectory Date Format.
 *
 * @since 2.0.0
 *
 * @return string
 */
function geodir_date_format() {
	$date_format = get_option( 'date_format' );
	if ( empty( $date_format ) ) {
		$date_format = 'F j, Y';
	} 
	return apply_filters( 'geodir_date_format', $date_format );
}

/**
 * GeoDirectory Time Format.
 *
 * @since 2.0.0
 *
 * @return string
 */
function geodir_time_format() {
	$time_format = get_option( 'time_format' );
	if ( empty( $time_format ) ) {
		$time_format = 'g:i a';
	}
	return apply_filters( 'geodir_time_format', $time_format );
}

/**
 * GeoDirectory Date Time Format.
 *
 * @since 2.0.0
 *
 * @param string|bool $sep Separator. Default null.
 * @return string
 */
function geodir_date_time_format( $sep = null ) {
	if ( $sep === null || $sep === false ) {
		$sep = ' ';
	}

	$date_time_format = geodir_date_format() . $sep . geodir_time_format();

	return apply_filters( 'geodir_date_time_format', $date_time_format, $sep );
}

/**
 * let_to_num function.
 *
 * This function transforms the php.ini notation for numbers (like '2M') to an integer.
 *
 * @since 2.0.0
 * @param $size
 * @return int
 */
function geodir_let_to_num( $size ) {
	$l   = substr( $size, -1 );
	$ret = substr( $size, 0, -1 );
	switch ( strtoupper( $l ) ) {
		case 'P':
			$ret *= 1024;
		case 'T':
			$ret *= 1024;
		case 'G':
			$ret *= 1024;
		case 'M':
			$ret *= 1024;
		case 'K':
			$ret *= 1024;
	}
	return $ret;
}

/**
 * Return the thousand separator for prices.
 * @since  2.0.0
 * @return string
 */
function geodir_get_price_thousand_separator() {
	$separator = apply_filters( 'geodir_get_price_thousand_separator', ',' );
	return stripslashes( $separator );
}

/**
 * Return the decimal separator for prices.
 * @since  2.0.0
 * @return string
 */
function geodir_get_price_decimal_separator() {
	$separator = apply_filters( 'geodir_get_price_decimal_separator', '.' );
	return $separator ? stripslashes( $separator ) : '.';
}

/**
 * Return the number of decimals after the decimal point.
 * @since  2.0.0
 * @return int
 */
function geodir_get_price_decimals() {
	$decimals = apply_filters( 'geodir_get_price_decimals', 2 );
	return absint( $decimals );
}

/**
 * Get rounding precision for internal GD calculations.
 * Will increase the precision of geodir_get_price_decimals by 2 decimals, unless GEODIR_ROUNDING_PRECISION is set to a higher number.
 *
 * @since 2.0.0
 * @return int
 */
function geodir_get_rounding_precision() {
	$precision = geodir_get_price_decimals() + 2;
	if ( absint( GEODIR_ROUNDING_PRECISION ) > $precision ) {
		$precision = absint( GEODIR_ROUNDING_PRECISION );
	}
	return $precision;
}

/**
 * Format decimal numbers ready for DB storage.
 *
 * Sanitize, remove decimals, and optionally round + trim off zeros.
 *
 * This function does not remove thousands - this should be done before passing a value to the function.
 *
 * @since 2.0.0
 *
 * @param  float|string $number Expects either a float or a string with a decimal separator only (no thousands)
 * @param  mixed $dp number of decimal points to use, blank to use geodir_get_price_decimals, or false to avoid all rounding.
 * @param  bool $trim_zeros from end of string
 * @return string
 */
function geodir_format_decimal( $number, $dp = false, $trim_zeros = false ) {
	$locale   = localeconv();
	$decimals = array( geodir_get_price_decimal_separator(), $locale['decimal_point'], $locale['mon_decimal_point'] );

	// Remove locale from string.
	if ( ! is_float( $number ) ) {
		$number = str_replace( $decimals, '.', $number );
		$number = preg_replace( '/[^0-9\.,-]/', '', geodir_clean( $number ) );
	}

	if ( false !== $dp ) {
		$dp     = intval( '' == $dp ? geodir_get_price_decimals() : $dp );
		$number = number_format( floatval( $number ), $dp, '.', '' );

	// DP is false - don't use number format, just return a string in our format
	} elseif ( is_float( $number ) ) {
		// DP is false - don't use number format, just return a string using whatever is given. Remove scientific notation using sprintf.
		$number     = str_replace( $decimals, '.', sprintf( '%.' . geodir_get_rounding_precision() . 'f', $number ) );
		// We already had a float, so trailing zeros are not needed.
		$trim_zeros = true;
	}

	if ( $trim_zeros && strstr( $number, '.' ) ) {
		$number = rtrim( rtrim( $number, '0' ), '.' );
	}

	return $number;
}


/**
 * Retrieve the timezone string for a site until.
 *
 * @since 2.0.0
 * @return string PHP timezone string for the site
 */
function geodir_timezone_string() {
	$timezone_string = '';

	$timezones = timezone_identifiers_list();

	$_timezone_string = geodir_get_option( 'default_location_timezone_string' );
	if ( $_timezone_string && in_array( $_timezone_string, $timezones ) ) {
		$timezone_string = $_timezone_string;
	}

	if ( ! $timezone_string && ( $_timezone_string = trim( get_option('timezone_string') ) ) ) {
		if ( in_array( $_timezone_string, $timezones ) ) {
			$timezone_string = $_timezone_string;
		}
	}

	if ( ! $timezone_string ) {
		$timezone_string = 'UTC';
	}

	return apply_filters( 'geodir_timezone_string', $timezone_string );
}

/**
 * Retrieve the timezone offset.
 *
 * @since 2.0.0.96
 * @return string PHP timezone string for the site
 */
function geodir_timezone_utc_offset( $timezone_string = '', $dst = true ) {
	$offset = '';

	if ( empty( $timezone_string ) ) {
		$timezone_string = geodir_timezone_string();
	}

	$data = geodir_timezone_data( $timezone_string );

	$offset = $dst && ! empty( $data['is_dst'] ) ? $data['utc_offset_dst'] : $data['utc_offset'];

	return apply_filters( 'geodir_timezone_utc_offset', $offset, $timezone_string, $dst );
}

/**
 * Get timezone offset in seconds.
 *
 * @since  2.0.0
 * @return float
 */
function geodir_timezone_offset() {
	if ( $timezone = get_option( 'timezone_string' ) ) {
		$timezone_object = new DateTimeZone( $timezone );
		return $timezone_object->getOffset( new DateTime( 'now' ) );
	} else {
		return geodir_sanitize_float( get_option( 'gmt_offset', 0 ) ) * HOUR_IN_SECONDS;
	}
}

/**
 * Filters content and keeps only allowable HTML elements.
 *
 * This function makes sure that only the allowed HTML element names, attribute
 * names and attribute values plus only sane HTML entities will occur in
 * $string. You have to remove any slashes from PHP's magic quotes before you
 * call this function.
 *
 * The default allowed protocols are 'http', 'https', 'ftp', 'mailto', 'news',
 * 'irc', 'gopher', 'nntp', 'feed', 'telnet, 'mms', 'rtsp' and 'svn'. This
 * covers all common link protocols, except for 'javascript' which should not
 * be allowed for untrusted users.
 *
 * @since 2.0.0
 *
 * @param string $str               Content to filter through kses
 * @param array  $allowed_html      List of allowed HTML elements. Default NULL.
 * @return string Filtered content with only allowed HTML elements
 */
function geodir_sanitize_html_field( $str, $allowed_html = NULL ) {
	if ( $str === '' ) {
		return $str;
	}

	if ( ! is_array( $allowed_html ) ) {
		$allowed_html = wp_kses_allowed_html( 'post' );
	}

	$filtered = trim( wp_unslash( $str ) );
	$filtered = wp_kses( $filtered, $allowed_html );
	$filtered = balanceTags( $filtered ); // Balances tags
	$filtered = geodir_kses_safe_embed_attributes( $filtered ); // Neutralize dangerous protocols in embed data-* attributes.
	$filtered = geodir_kses_safe_aui_attributes( $filtered ); // Neutralize AUI popover-html triggers (rendered unsanitized).
	$filtered = geodir_kses_safe_lity_attributes( $filtered ); // Neutralize lightbox targets/options that are parsed as HTML.
	$filtered = geodir_kses_safe_carousel_attributes( $filtered ); // Neutralize carousel attributes that are concatenated into HTML.

	/**
	 * Filter a sanitized html field string.
	 *
	 * @since 2.0.0
	 *
	 * @param string $filtered The sanitized string.
	 * @param string $str   The string prior to being sanitized.
	 * @param string $allowed_html List of allowed HTML elements.
	 */
	return apply_filters( 'geodir_sanitize_html_field', $filtered, $str, $allowed_html );
}

/**
 * Neutralize dangerous URL protocols in data-* attributes used as resource URLs.
 *
 * @since 2.8.192
 *
 * @param string $str Sanitized HTML content.
 * @return string Content with unsafe embed data-* attributes removed.
 */
function geodir_kses_safe_embed_attributes( $str ) {
	if ( ! is_string( $str ) || $str === '' ) {
		return $str;
	}

	// Attributes that the frontend turns into a resource/iframe URL.
	$attributes = array( 'data-embed-url', 'data-src', 'data-embed' );

	$found = false;
	foreach ( $attributes as $attribute ) {
		if ( stripos( $str, $attribute ) !== false ) {
			$found = true;
			break;
		}
	}

	if ( ! $found ) {
		return $str;
	}

	/**
	 * Filter the URL protocols allowed in embed data-* attributes.
	 *
	 * @since 2.8.192
	 *
	 * @param array $protocols Allowed (lowercase) protocols.
	 */
	$allowed_protocols = apply_filters( 'geodir_embed_attribute_allowed_protocols', array( 'http', 'https' ) );
	$allowed_protocols = array_map( 'strtolower', (array) $allowed_protocols );

	$pattern = '#\b(data-(?:embed-url|embed|src))\s*=\s*(["\'])(.*?)\2#is';

	$filtered = preg_replace_callback( $pattern, function( $matches ) use ( $allowed_protocols ) {
		$value = $matches[3];

		// Decode entities so obfuscated schemes (e.g. java&#115;cript:) are caught,
		// and drop whitespace/control chars browsers ignore before the scheme.
		$test = html_entity_decode( $value, ENT_QUOTES, 'UTF-8' );
		$test = preg_replace( '/[\s\x00-\x20]+/', '', $test );

		if ( $test !== '' && preg_match( '#^([a-z][a-z0-9+.\-]*):#i', $test, $scheme ) ) {
			if ( ! in_array( strtolower( $scheme[1] ), $allowed_protocols, true ) ) {
				// Disallowed scheme: blank the value, keeping the (harmless) attribute.
				return $matches[1] . '=' . $matches[2] . $matches[2];
			}
		}

		return $matches[0];
	}, $str );

	return null === $filtered ? $str : $filtered;
}

/**
 * Neutralize AyeCode UI HTML popover triggers in user supplied content.
 *
 * @since 2.8.200
 *
 * @param string $str HTML content.
 * @return string Content with unsafe AUI toggle values neutralized.
 */
function geodir_kses_safe_aui_attributes( $str ) {
	if ( ! is_string( $str ) || $str === '' || ( stripos( $str, 'toggle' ) === false && stripos( $str, 'data-rule-oninvalid' ) === false ) ) {
		return $str;
	}

	$filtered = $str;

	// AUI conditional fields copy data-rule-oninvalid into an inline oninvalid event handler: never allow it in user content.
	if ( stripos( $filtered, 'data-rule-oninvalid' ) !== false ) {
		$_filtered = preg_replace( '#(?<![\w\-])(data-rule-oninvalid)\s*=\s*("[^"]*"|\'[^\']*\'|[^\s>]+)#i', '$1=""', $filtered );

		if ( null !== $_filtered ) {
			$filtered = $_filtered;
		}
	}

	// data-toggle / data-bs-toggle with a double quoted, single quoted or unquoted value.
	$pattern = '#(?<![\w\-])(data-(?:bs-)?toggle)\s*=\s*("[^"]*"|\'[^\']*\'|[^\s>]+)#i';

	$_filtered = stripos( $filtered, 'toggle' ) === false ? $filtered : preg_replace_callback( $pattern, function( $matches ) {
		$value = $matches[2];
		$quote = ( $value[0] === '"' || $value[0] === "'" ) ? $value[0] : '';

		if ( $quote ) {
			$value = substr( $value, 1, -1 );
		}

		// Toggle values never need entities, so treat any entity as an obfuscation attempt.
		if ( strpos( $value, '&' ) === false && stripos( $value, 'popover-html' ) === false ) {
			return $matches[0];
		}

		$quote = $quote ? $quote : '"';

		return $matches[1] . '=' . $quote . 'popover' . $quote;
	}, $filtered );

	if ( null !== $_filtered ) {
		$filtered = $_filtered;
	}

	/**
	 * Filter the content after unsafe AUI toggle attributes are neutralized.
	 *
	 * @since 2.8.200
	 *
	 * @param string $filtered Filtered content.
	 * @param string $str      Original content.
	 */
	return apply_filters( 'geodir_kses_safe_aui_attributes', $filtered, $str );
}

/**
 * Neutralize lightbox (lity) attributes in user supplied content.
 *
 * The lightbox script reads data-lity-target and data-lity / data-lity-options
 * from the clicked element. A target is passed to jQuery, which parses a HTML
 * shaped value as HTML, and the options can replace the lightbox template. Both
 * allow script execution from content that is otherwise kses safe.
 *
 * @since 2.8.206
 *
 * @param string $str HTML content.
 * @return string Content with unsafe lightbox attribute values blanked.
 */
function geodir_kses_safe_lity_attributes( $str ) {
	if ( ! is_string( $str ) || $str === '' || stripos( $str, 'data-lity' ) === false ) {
		return $str;
	}

	// data-lity / data-lity-target / data-lity-options with a double quoted, single quoted or unquoted value.
	$pattern = '#(?<![\w\-])(data-lity(?:-target|-options)?)\s*=\s*("[^"]*"|\'[^\']*\'|[^\s>]+)#i';

	$filtered = preg_replace_callback( $pattern, function( $matches ) {
		$value = $matches[2];
		$quote = ( $value[0] === '"' || $value[0] === "'" ) ? $value[0] : '';

		if ( $quote ) {
			$value = substr( $value, 1, -1 );
		}

		if ( $value === '' ) {
			return $matches[0];
		}

		if ( strtolower( $matches[1] ) === 'data-lity-target' ) {
			// Decode entities so an encoded payload (e.g. &lt;img onerror=...&gt;) is caught,
			// and drop whitespace/control chars browsers ignore before the scheme.
			$test = html_entity_decode( $value, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
			$test = preg_replace( '/[\s\x00-\x20]+/', '', $test );

			$safe = ! preg_match( '#[<>"\'`]#', $test );

			if ( $safe && preg_match( '#^([a-z][a-z0-9+.\-]*):#i', $test, $scheme ) ) {
				$safe = in_array( strtolower( $scheme[1] ), array( 'http', 'https' ), true );
			}

			if ( $safe ) {
				return $matches[0];
			}
		}

		// Options are never needed in user content, and an unsafe target is dropped:
		// blank the value, keeping the (harmless) attribute.
		$quote = $quote ? $quote : '"';

		return $matches[1] . '=' . $quote . $quote;
	}, $str );

	if ( null === $filtered ) {
		$filtered = $str;
	}

	/**
	 * Filter the content after unsafe lightbox attributes are neutralized.
	 *
	 * @since 2.8.206
	 *
	 * @param string $filtered Filtered content.
	 * @param string $str      Original content.
	 */
	return apply_filters( 'geodir_kses_safe_lity_attributes', $filtered, $str );
}

/**
 * Neutralize AyeCode UI carousel attributes in user supplied content.
 *
 * The multiple items carousel script reads data-limit_show and data-cols_show
 * from any .carousel-multiple-items element and concatenates the values into
 * HTML, so a crafted value allows script execution from otherwise kses safe content.
 * These attributes only ever need a positive integer.
 *
 * The listings carousel script reads data-indicators-class / data-bs-indicators-class
 * from any .geodir-posts-carousel element and concatenates the value into the HTML
 * of the carousel controls. That value only ever needs CSS class names.
 *
 * @since 2.8.211
 * @since 2.8.212 Sanitize data-indicators-class & data-bs-indicators-class.
 *
 * @param string $str HTML content.
 * @return string Content with carousel attribute values forced to integers / class names.
 */
function geodir_kses_safe_carousel_attributes( $str ) {
	if ( ! is_string( $str ) || $str === '' || ( stripos( $str, 'data-limit_show' ) === false && stripos( $str, 'data-cols_show' ) === false && stripos( $str, 'indicators-class' ) === false ) ) {
		return $str;
	}

	// data-limit_show / data-cols_show / data-(bs-)indicators-class with a double quoted, single quoted or unquoted value.
	$pattern = '#(?<![\w\-])(data-(?:limit_show|cols_show|(?:bs-)?indicators-class))\s*=\s*("[^"]*"|\'[^\']*\'|[^\s>]+)#i';

	$filtered = preg_replace_callback( $pattern, function( $matches ) {
		$value = $matches[2];
		$quote = ( $value[0] === '"' || $value[0] === "'" ) ? $value[0] : '';

		if ( $quote ) {
			$value = substr( $value, 1, -1 );
		}

		$value = trim( html_entity_decode( $value, ENT_QUOTES | ENT_HTML5, 'UTF-8' ) );

		if ( substr( strtolower( $matches[1] ), -16 ) === 'indicators-class' ) {
			// Class names only (eg: "mb-3 d-none d-md-block").
			$value = $value !== '' ? (string) geodir_sanitize_html_class( preg_split( '/\s+/', $value ) ) : '';
		} else {
			$value = preg_match( '/^\d+$/', $value ) && absint( $value ) > 0 ? (string) absint( $value ) : '';
		}

		return $matches[1] . '="' . esc_attr( $value ) . '"';
	}, $str );

	if ( null === $filtered ) {
		$filtered = $str;
	}

	/**
	 * Filter the content after unsafe carousel attributes are neutralized.
	 *
	 * @since 2.8.211
	 *
	 * @param string $filtered Filtered content.
	 * @param string $str      Original content.
	 */
	return apply_filters( 'geodir_kses_safe_carousel_attributes', $filtered, $str );
}

/**
 * Sanitizes a multiline string from user input or from the database.
 *
 * The function is like sanitize_text_field(), but preserves
 * new lines (\n) and other whitespace, which are legitimate
 * input in textarea elements.
 *
 * @see sanitize_text_field()
 *
 * @since 2.0.0
 *
 * @param string $str String to sanitize.
 * @return string Sanitized string.
 */
function geodir_sanitize_textarea_field( $str ) {
	if ( $str === '' ) {
		return $str;
	}

	$filtered = trim( wp_unslash( $str ) );
	if ( function_exists( 'sanitize_textarea_field' ) ) {
		$filtered = sanitize_textarea_field( $filtered );
	} else {
		$filtered = sanitize_text_field( $filtered );
	}

	/**
	 * Filter a sanitized multiline string.
	 *
	 * @since 2.0.0
	 *
	 * @param string $filtered The sanitized string.
	 * @param string $string   The string prior to being sanitized.
	 */
	return apply_filters( 'geodir_sanitize_textarea_field', $filtered, $str );
}

/**
 * Check whether a user is allowed to use shortcodes in a listing field.
 *
 * @since 2.8.212
 *
 * @param int    $user_id User ID.
 * @param string $field   Optional. Field key. Default 'post_content'.
 * @return bool True if allowed.
 */
function geodir_user_can_use_shortcodes( $user_id, $field = 'post_content' ) {
	$user_id = absint( $user_id );
	$can_use = false;

	if ( $user_id ) {
		if ( user_can( $user_id, 'manage_options' ) ) {
			$can_use = true;
		} else if ( $field === 'post_content' ) {
			$user  = get_userdata( $user_id );
			$roles = ! empty( $user->roles ) && is_array( $user->roles ) ? $user->roles : array();

			if ( ! empty( $roles ) ) {
				$allowed_roles = geodir_get_option( 'shortcodes_allowed_roles', array( 'administrator' ) );

				if ( empty( $allowed_roles ) || ! is_array( $allowed_roles ) ) {
					$allowed_roles = array();
				}

				$allowed_roles[] = 'administrator'; // Admin always allowed to use shortcodes in description.

				foreach ( $roles as $role ) {
					if ( in_array( $role, $allowed_roles ) ) {
						$can_use = true;
						break;
					}
				}
			}
		}
	}

	/**
	 * Filters whether a user is allowed to use shortcodes in listing content.
	 *
	 * @since 2.8.212
	 *
	 * @param bool   $can_use True if allowed.
	 * @param int    $user_id User ID.
	 * @param string $field   Field key.
	 */
	return (bool) apply_filters( 'geodir_user_can_use_shortcodes', $can_use, $user_id, $field );
}

/**
 * Strip shortcodes/blocks from content.
 *
 * Shortcodes are kept when the current user is allowed to use them in the field
 * (see geodir_user_can_use_shortcodes()).
 *
 * @since 2.8.120
 * @since 2.8.212 Added the $field parameter.
 *
 * @param string $content Content to sanitize.
 * @param string $field   Optional. Field key. Default 'post_content'.
 * @return string Sanitized Content.
 */
function geodir_strip_shortcodes( $content, $field = 'post_content' ) {
	if ( empty( $content ) ) {
		return $content;
	}

	if ( ! ( str_contains( $content, '[' ) && str_contains( $content, ']' ) ) ) {
		return $content;
	}

	// Administrators in any field, "Allow shortcodes in description to" roles in the description only.
	$strip = ! ( is_user_logged_in() && geodir_user_can_use_shortcodes( get_current_user_id(), $field ) );

	if ( $strip ) {
		// A backslash inside a tag name ([embe\d], [gd_post_badg\e ...]) hides the shortcode here, but the value
		// is unslashed later (on save and on output), turning it back into a working shortcode. When removing the
		// backslashes reveals a shortcode, remove them so it is stripped below.
		if ( strpos( $content, '\\' ) !== false ) {
			$unescaped = preg_replace_callback(
				'/\[\/?[^\[\]\s\/]*\\\\[^\[\]\s\/]*/',
				function( $match ) {
					return str_replace( '\\', '', $match[0] );
				},
				$content
			);

			if ( is_string( $unescaped ) && $unescaped !== $content && strip_shortcodes( $unescaped ) !== $unescaped ) {
				$content = $unescaped;
			}
		}

		// strip_shortcodes() makes a single pass, so a nested shortcode such as
		// [gd_dynamic_conten[gd_tags]t ...] rebuilds a working shortcode once the
		// inner one is removed. Keep stripping until the content stops changing.
		$filtered = $content;
		$max_passes = 20;

		for ( $pass = 0; $pass < $max_passes; $pass++ ) {
			$previous = $filtered;
			$filtered = strip_shortcodes( $filtered );

			if ( $filtered === $previous ) {
				break;
			}
		}

		// Still changing after the pass limit: disable any remaining shortcode brackets.
		if ( $filtered !== $previous ) {
			$filtered = str_replace( array( '[', ']' ), array( '&#91;', '&#93;' ), $filtered );
		}

		$filtered = trim( $filtered );
	} else {
		$filtered = $content;
	}

	/**
	 * Filter a sanitized content.
	 *
	 * @since 2.8.120
	 *
	 * @param string $filtered The sanitized content.
	 * @param string $content  The content prior to being sanitized.
	 */
	return apply_filters( 'geodir_strip_shortcodes', $filtered, $strip, $content );
}

/**
 * Sanitizes a keyword.
 *
 * @since 2.0.0.82
 *
 * @param string $keyword Keyword to sanitize.
 * @param string $extra Extra parameter. Default empty.
 * @return string Sanitized keyword.
 */
function geodir_sanitize_keyword( $keyword, $extra = '' ) {
	$raw_keyword = $keyword;

	$keyword = trim( $keyword );
	if ( ! $keyword ) {
		return $keyword;
	}

	// Converts a number of HTML entities into their special characters.
	$keyword = stripslashes( wp_specialchars_decode( $keyword, ENT_QUOTES ) );

	// Converts all accent characters to ASCII characters.
	$keyword = remove_accents( $keyword );

	// Properly strip all HTML tags including script and style.
	$keyword = wp_strip_all_tags( $keyword );

	$replacements = geodir_keyword_replacements();
	if ( ! empty( $replacements ) ) {
		$keyword = str_replace( array_keys( $replacements ), array_values( $replacements ), $keyword );
	}

	// Converts string to lower case.
	$keyword = geodir_strtolower( $keyword );

	// Normalize EOL characters and strip duplicate whitespace.
	$keyword = normalize_whitespace( $keyword );

	/**
	 * Filter sanitized keyword.
	 *
	 * @since 2.0.0.82
	 *
	 * @param string $keyword Keyword to sanitize.
	 * @param string $raw_keyword Original keyword to sanitize.
	 * @param string $extra Extra parameter.
	 */
	return apply_filters( 'geodir_sanitize_keyword', $keyword, $raw_keyword, $extra );
}

/**
 * Characters replacements for keyword sanitization.
 *
 * @since 2.0.0.82
 *
 * @return array Characters replacements.
 */
function geodir_keyword_replacements() {
	//^*=;:
	$replacements = array(
		'‘'       => '',
		'’'       => '',
		"'"       => '',
		'"'       => '',
		'”'       => '',
		'“'       => '',
		'„'       => '',
		'´'       => '',
		'`'       => '',
		'!'       => '',
		'?'       => '',
		'|'       => '',
		'&#038;'  => '',
		'&#8217;' => '',
		'&amp;'   => ' ',
		'&shy;'   => ' ',
		'&nbsp;'  => ' ',
		'@'       => ' ',
		'€'       => ' ',
		'®'       => ' ',
		'©'       => ' ',
		'™'       => ' ',
		'×'       => ' ',
		'~'       => ' ',
		'…'       => ' ',
		'-'       => ' ',
		'–'       => ' ',
		'—'       => ' ',
		'('       => ' ',
		')'       => ' ',
		'{'       => ' ',
		'}'       => ' ',
		'['       => ' ',
		']'       => ' ',
		'+'       => ' ',
		","       => ' ',
		"^"       => ' ',
		"="       => ' ',
		"/*"       => ' ',
		"*/"       => ' ',
		//'&'       => ' ',
		//'#'       => ' ',
		//'$'       => ' ',
		//'%'       => ' ',
		//'%'       => '*',
		//';'       => '',
		//':'       => '',
		//'/'       => '',
		//'\\'      => '',
		//'<'       => '',
		//'>'       => '',
	);

	/**
	 * Filter characters replacements for keyword sanitization.
	 *
	 * @since 2.0.0.82
	 *
	 * @param array $replacements Characters replacements.
	 */
	return apply_filters( 'geodir_keyword_replacements', $replacements );
}

/**
 * Strip block content to shortcodes only.
 *
 * @param $content
 * @since 2.1
 *
 * @return mixed
 */
function geodir_blocks_to_shortcodes($content){
	return preg_replace('/\n(\s*\n)+/', "\n",wp_strip_all_tags( $content ) );
}

/**
 * Replaces some entities formatted back to normal.
 *
 * This reverses some entities formatted by wptexturize().
 * Ex: replace "&#038;" to "&".
 *
 * @param string $text  The text to be formatted.
 * @return string The string replaced with HTML entities.
 */
function geodir_untexturize( $text ) {
	$orig_text = $text;

	$replacements = array(
		'&#038;'  => '&',
	);

	/**
	 * Replacements entities.
	 *
	 * @since 2.1.0.20
	 *
	 * @param array  $replacements Replacements array.
	 * @param string $text The text to be formatted.
	 */
	$replacements = apply_filters( 'geodir_untexturize_replacements', $replacements, $text );

	$text = str_replace( array_keys( $replacements ), array_values( $replacements ), $text );

	/**
	 * Filter the formatted text.
	 *
	 * @since 2.1.0.20
	 *
	 * @param string $text The text to be formatted.
	 * @param string $orig_text The original text.
	 */
	return apply_filters( 'geodir_untexturize', $text, $orig_text );
}

/**
 * Replaces formatted entities with back to common plain text characters .
 *
 * As an example,
 *
 *    &#8217;cause today&#8217;s effort makes it worth tomorrow&#8217;s &#8220;holiday&#8221; &#8230;
 *
 * Becomes:
 *
 *    'cause today's effort makes it worth tomorrow's "holiday" ...
 *
 * @since 2.1.1.9
 *
 * @param string $text  The text to be formatted.
 * @return string The string replaced with HTML entities.
 */
function geodir_unwptexturize( $text ) {
	if ( $text == '' ) {
		return $text;
	}

	$replacements = array(
		'“'       => '"', // left double curly quotation mark
		'”'       => '"', // right double curly quotation mark
		'‘'       => "'", // left double curly quotation mark
		'’'       => "'", // right double curly quotation mark
		'&#8216;' => "'", // left single quotation mark
		'&#8217;' => "'", // right single quotation mark
		'&#8218;' => "'", // single low 9 quotation mark
		'&#8220;' => '"', // left double quotation mark
		'&#8221;' => '"', // right double quotation mark
		'&#8222;' => '"', // double low 9 quotation mark
		'&#8242;' => "'", // prime mark
		'&#8243;' => '"', // double prime mark
	);

	/**
	 * Filters the character replacements.
	 *
	 * @since 2.1.1.9
	 *
	 * @param array  $replacements Array of replacements.
	 * @param string $text  The text to be formatted.
	 */
	$replacements = apply_filters( 'geodir_unwptexturize_replacements', $replacements, $text );

	$text = str_replace( array_keys( $replacements ), array_values( $replacements ), $text );

	return $text;
}

/**
 * Parses a mixed input value into a safe float.
 *
 * @since 2.8.182
 *
 * @param mixed $value The value to parse.
 * @return float|null Parsed float value on success, or null on failure/non-finite numbers.
 */
function geodir_parse_float( $value ) {
	if ( is_numeric( $value ) ) {
		$number = (float) $value;
	} elseif ( is_string( $value ) ) {
		$locale        = localeconv();
		$decimal_point = ! empty( $locale['decimal_point'] ) ? $locale['decimal_point'] : '.';
		$value         = trim( $value );
		$value         = rtrim( $value, ',.' );
		$last_comma    = strrpos( $value, ',' );
		$last_dot      = strrpos( $value, '.' );

		if ( false !== $last_comma && false !== $last_dot ) {
			if ( $last_comma > $last_dot ) {
				// "1.234,56" -> "1234.56"
				$value = (float) str_replace( array( '.', ',' ), array( '', '.' ), $value );
			} else {
				// "1,234.56" -> "1234.56"
				$value = (float) str_replace( ',', '', $value );
			}
		} elseif ( false !== $last_comma ) {
			// "12,5" -> "12.5"
			$value = (float) str_replace( $decimal_point, '.', $value );
		}

		if ( '' === $value || ! is_numeric( $value ) ) {
			if ( (float) $value > 0 || (float) $value < 0 ) {
				$number = (float) $value;
			} else {
				return null;
			}
		}

		$number = (float) $value;
	} else {
		return null;
	}

	return is_finite( $number ) ? $number : null;
}

/**
 * Sanitizes a float value.
 *
 * @since 2.2.6
 * @since 2.8.182 Added $type parameter.
 *
 * @param mixed  $value The value to sanitize.
 * @param string $type  Optional The context. Default empty string.
 * @return float Sanitized float value.
 */
function geodir_sanitize_float( $value, $type = '' ) {
	if ( $type === 'lat' || $type === 'lng' || $type === 'lon' ) {
		return geodir_sanitize_latlon( $value, $type );
	}

	$number = geodir_parse_float( $value );

	return null === $number ? 0.0 : $number;
}

/**
 * Sanitizes a geographic coordinate (latitude or longitude).
 *
 * @since 2.8.182
 *
 * @param mixed      $value   The coordinate value to sanitize.
 * @param string     $type    Coordinate type: 'lat' for latitude, 'lng' or 'lon' for longitude. Default 'lng'.
 * @param mixed|null $default Fallback value if parsing fails. Can be a numeric default or null. Default 0.
 * @return float|null Sanitized coordinate float, or the default value on failure.
 */
function geodir_sanitize_latlon( $value, $type = 'lng', $default = 0.0 ) {
	$number = geodir_parse_float( $value );

	if ( null === $number ) {
		return $default === null ? null : $default;
	}

	if ( 'lat' === $type ) {
		// Restrict latitude between -90 and 90.
		return max( -90.0, min( 90.0, $number ) );
	} else {
		// Restrict longitude between -180 and 180.
		return max( -180.0, min( 180.0, $number ) );
	}
}

/**
 * Sanitize an HTML tag name against a list of allowed tags.
 *
 * @since 2.8.198
 *
 * @param string $tag     The tag name to check.
 * @param string $default Optional. Tag to use when the value is not allowed. Default 'div'.
 * @param array  $allowed Optional. Allowed tag names.
 * @return string Safe tag name.
 */
function geodir_sanitize_html_tag( $tag, $default = 'div', $allowed = array() ) {
	if ( empty( $allowed ) || ! is_array( $allowed ) ) {
		$allowed = array( 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'p', 'div', 'span', 'strong', 'b', 'em', 'i', 'small', 'label', 'li', 'dt', 'dd', 'figcaption' );
	}

	/**
	 * Filters the allowed HTML tag names for user supplied tag arguments.
	 *
	 * @since 2.8.198
	 *
	 * @param array  $allowed Allowed tag names.
	 * @param string $tag     The requested tag.
	 */
	$allowed = (array) apply_filters( 'geodir_allowed_html_tag_names', $allowed, $tag );

	$tag = is_scalar( $tag ) ? strtolower( trim( (string) $tag ) ) : '';

	if ( $tag !== '' && preg_match( '/^[a-z][a-z0-9]*$/', $tag ) && in_array( $tag, $allowed, true ) ) {
		return $tag;
	}

	$default = is_scalar( $default ) ? strtolower( trim( (string) $default ) ) : '';

	return ( $default !== '' && preg_match( '/^[a-z][a-z0-9]*$/', $default ) && in_array( $default, $allowed, true ) ) ? $default : 'div';
}

/**
 * Emulate the WP native sanitize_html_class to sanitize css class.
 *
 * @since 2.2.22
 *
 * @param string $value String value to sanitize.
 *
 * @return string
 */
function geodir_sanitize_html_class( $string ) {
	if ( empty( $string ) ) {
		return $string;
	}

	if ( ! is_array( $string ) ) {
		$string = explode( ' ', $string );
	}

	$string = array_filter( array_map( 'sanitize_html_class', $string ) );
	$string = trim( implode( ' ', $string ) );

	return $string;
}

/**
 * Sanitize an email address.
 *
 * Runs sanitize_email(), then removes characters that are valid in an email
 * local part but unsafe when the email is output in HTML/JS contexts.
 *
 * @since 2.8.189
 *
 * @param string $email   Email address.
 * @param string $context Optional. Context in which the email is sanitized. Default empty.
 * @return string Sanitized email address, or empty string if invalid.
 */
function geodir_sanitize_email( $email, $context = '' ) {
	if ( ! is_scalar( $email ) ) {
		return '';
	}

	$sanitized = sanitize_email( geodir_clean( (string) $email ) );

	if ( '' === $sanitized ) {
		return '';
	}

	/**
	 * Filters the characters removed from a sanitized email address.
	 *
	 * @since 2.8.189
	 *
	 * @param string[] $strip_chars Characters to remove.
	 * @param string   $sanitized   Sanitized email address.
	 * @param string   $context     Context in which the email is sanitized.
	 */
	$strip_chars = apply_filters( 'geodir_sanitize_email_strip_chars', array( '`' ), $sanitized, $context );

	if ( ! empty( $strip_chars ) && is_array( $strip_chars ) ) {
		$sanitized = str_replace( $strip_chars, '', $sanitized );
	}

	/**
	 * Filters the sanitized email address.
	 *
	 * @since 2.8.189
	 *
	 * @param string $sanitized Sanitized email address.
	 * @param string $email     Original email address.
	 * @param string $context   Context in which the email is sanitized.
	 */
	$sanitized = apply_filters( 'geodir_sanitize_email', $sanitized, $email, $context );

	if ( ! is_scalar( $sanitized ) ) {
		return '';
	}

	$sanitized = sanitize_email( (string) $sanitized );

	if ( ! is_email( $sanitized ) ) {
		return '';
	}

	return $sanitized;
}
/**
 * JavaScript Minifier.
 *
 * @since 2.3.71
 *
 * @param string $script Input JavaScript.
 * @return string Minified JavaScript.
 */
function geodir_minify_js( $script ) {
	if ( trim( $script ) === "" ) {
		return $script;
	}

	$script = preg_replace(
		array(
			// Remove comment(s)
			'#\s*("(?:[^"\\\]++|\\\.)*+"|\'(?:[^\'\\\\]++|\\\.)*+\')\s*|\s*\/\*(?!\!|@cc_on)(?>[\s\S]*?\*\/)\s*|\s*(?<![\:\=])\/\/.*(?=[\n\r]|$)|^\s*|\s*$#',
			// Remove white-space(s) outside the string and regex
			'#("(?:[^"\\\]++|\\\.)*+"|\'(?:[^\'\\\\]++|\\\.)*+\'|\/\*(?>.*?\*\/)|\/(?!\/)[^\n\r]*?\/(?=[\s.,;]|[gimuy]|$))|\s*([!%&*\(\)\-=+\[\]\{\}|;:,.<>?\/])\s*#s',
			// Remove the last semicolon
			'#;+\}#',
			// Minify object attribute(s) except JSON attribute(s). From `{'foo':'bar'}` to `{foo:'bar'}`
			'#([\{,])([\'])(\d+|[a-z_][a-z0-9_]*)\2(?=\:)#i',
			// --ibid. From `foo['bar']` to `foo.bar`
			'#([a-z0-9_\)\]])\[([\'"])([a-z_][a-z0-9_]*)\2\]#i'
		),
		array(
			'$1',
			'$1$2',
			'}',
			'$1$3',
			'$1.$3'
		),
		$script
	);

	return $script;
}

/**
 * Strip event-handler attributes (onerror, onclick, ...), dangerous URL
 * schemes in href/src, and a blacklist of dangerous tags from $content,
 * IN PLACE, without touching anything else in the string.
 *
 * @since 2.8.168
 *
 * @param string $content Content to strip.
 *
 * @return string Content with dangerous constructs removed.
 */
function geodir_esc_js_attrs_strip( $content ) {
	// An unquoted attribute value / tag body ends at whitespace, a literal
	// '>', or an entity-encoded '>' (&gt; or its numeric forms) -- matching
	// only a literal '>' would let content past an entity-encoded '&gt;'
	// (which has no literal '>' anywhere) get swallowed into the match.
	$gt = '&gt;|&#0*62;?|&#[xX]0*3[eE];?';

	// Event-handler attributes, quoted or unquoted.
	$content = preg_replace( '/[\s\/"\']+on[a-z0-9]+\s*=\s*(?:"[^"]*"|\'[^\']*\'|(?:(?!' . $gt . '|>|\s).)*)/i', '', $content );

	// javascript:/data:/vbscript: URLs in href/src, quoted or unquoted.
	$content = preg_replace( '/\b(href|src)(\s*=\s*)(["\']?)\s*(?:javascript|data|vbscript)\s*:(?:(?!' . $gt . '|>|["\'\s]).)*/i', '$1$2$3', $content );

	// Dangerous tags outright, raw or entity-encoded, opening or closing.
	// Delimiter is '~' (not '#') because the $gt alternation contains literal '#' characters.
	$dangerous_tags = array( 'script', 'style', 'iframe', 'object', 'embed', 'svg', 'math', 'link', 'meta', 'base', 'form', 'video', 'audio', 'source', 'template', 'noscript', 'applet', 'frame', 'frameset' );
	foreach ( $dangerous_tags as $tag ) {
		$content = preg_replace( '~(?:<|&lt;)\s*/?\s*' . $tag . '\b(?:(?!' . $gt . '|>).)*(?:>|' . $gt . ')~i', '', $content );
	}

	return $content;
}

/**
 * Fully HTML-entity-decode a string, repeating until it stops changing.
 *
 * Runs html_entity_decode() in a loop so that multiply-encoded values are
 * resolved all the way down to their literal characters. For example
 * "&amp;#39;" decodes to "&#39;" on the first pass and to "'" on the second.
 * Should be used within attribute escaping before esc_js().
 *
 * @since 2.8.195
 *
 * @param string $string The value to decode. Non-scalar values decode to an empty string.
 * @param int    $max    Optional. Maximum number of decode passes, as a safety bound
 *                       Default 0, which decodes until the value is stable (recommended).
 * @return string The fully entity-decoded string.
 */
function geodir_html_entity_decode_deep( $string, $max = 0 ) {
	$string = is_scalar( $string ) ? (string) $string : '';

	$limit = $max > 0 ? $max : strlen( $string ) + 1;

	for ( $i = 0; $i < $limit && strpos( $string, '&' ) !== false; $i++ ) {
		$decoded = html_entity_decode( $string, ENT_QUOTES | ENT_HTML5, 'UTF-8' );

		if ( $decoded === $string ) {
			break;
		}

		$string = $decoded;
	}

	return $string;
}

/**
 * Remove JS-executing attributes/tags from $content while leaving the rest
 * of the string exactly as given — including its original entity-encoding
 * (raw "<img>" stays raw, "&lt;img&gt;" stays "&lt;img&gt;"). Only the
 * dangerous parts (onerror=, javascript: URLs, <script> etc.) are removed.
 *
 * @since 2.8.182
 *
 * @param string $content The (possibly HTML-entity-encoded) content to sanitize.
 * @param array  $args    Optional context passed to the allowed_html/protocols filters (fallback path only).
 *
 * @return string Sanitized content, same encoding as input unless the fallback path is used.
 */
function geodir_esc_js_attrs( $content, $args = array() ) {
	$content = is_scalar( $content ) ? (string) $content : '';

	if ( '' === trim( $content ) ) {
		return $content;
	}

	// Skip the escaping when not required.
	if ( strpos( $content, '<' ) === false && strpos( $content, '&' ) === false ) {
		return $content;
	}

	$orig_content = $content;
	$cleaned      = geodir_esc_js_attrs_strip( $content );

	// Decode the cleaned string to a fixed point and re-check it: if anything
	// dangerous is still hiding there, it was nested behind extra encoding
	// layers that the direct pass above couldn't see as plain text.
	$decoded = $cleaned;

	if ( false !== strpos( $decoded, '&' ) ) {
		for ( $i = 0; $i < 10; $i++ ) {
			$next = html_entity_decode( $decoded, ENT_QUOTES, 'UTF-8' );
			if ( $next === $decoded ) {
				break;
			}
			$decoded = $next;
		}
	}

	if ( geodir_esc_js_attrs_strip( $decoded ) !== $decoded ) {
		// Nested-encoding evasion detected. Fall back to the strictly safe
		// default-DENY path: full wp_kses() allowlist, re-encoded for
		// attribute embedding, instead of the format-preserving result.
		$allowed_html = array(
			'div'    => array(
				'class'             => true,
				'style'             => true,
				'role'              => true,
				'id'                => true,
				'data-bs-container' => true,
				'data-argument'     => true,
			),
			'span'   => array(
				'class' => true,
				'style' => true,
				'id'    => true,
			),
			'label'  => array(
				'class' => true,
				'for'   => true,
				'title' => true,
				'style' => true,
			),
			'input'  => array(
				'class'        => true,
				'type'         => true,
				'name'         => true,
				'id'           => true,
				'value'        => true,
				'checked'      => true,
				'autocomplete' => true,
				'min'          => true,
				'max'          => true,
				'step'         => true,
				'lang'         => true,
				'disabled'     => true,
				'readonly'     => true,
				'placeholder'  => true,
			),
			'b'      => array(),
			'strong' => array(),
			'i'      => array(),
			'em'     => array(),
			'br'     => array(),
			'a'      => array(
				'href'   => true,
				'title'  => true,
				'target' => true,
				'rel'    => true,
			),
			'img'    => array(
				'src'    => true,
				'alt'    => true,
				'width'  => true,
				'height' => true,
			),
		);

		/**
		 * Filter the allowed HTML for AUI_Component_Helper::esc_js_attrs() fallback path.
		 *
		 * @param array  $allowed_html Allowed tags/attributes for wp_kses().
		 * @param string $decoded      Fully decoded content about to be sanitized.
		 * @param string $content      Original content before any processing.
		 * @param array  $args         Optional context.
		 */
		$allowed_html = apply_filters( 'geodir_esc_js_attrs_allowed_html', $allowed_html, $decoded, $content, $args, $orig_content );

		$allowed_protocols = apply_filters(
			'geodir_esc_js_attrs_allowed_protocols',
			array( 'http', 'https', 'mailto', 'tel' ),
			$args
		);

		$safe = wp_kses( geodir_esc_js_attrs_strip( $decoded ), $allowed_html, $allowed_protocols );

		return esc_attr( $safe );
	}

	// kses-free path cannot ADD attributes, so enforce noopener on
	// target=_blank links (raw or entity-encoded) to prevent reverse tabnabbing.
	$cleaned = preg_replace_callback(
		'#(?:<|&lt;)\s*a\b[^>]*\btarget\s*=\s*(["\'])_blank\1[^>]*(?:>|&gt;)#i',
		function ( $m ) {
			if ( false !== stripos( $m[0], 'rel=' ) ) {
				return $m[0];
			}
			return preg_replace( '#(<|&lt;)\s*a\b#i', '$1a rel="noopener noreferrer"', $m[0], 1 );
		},
		$cleaned
	);

	return $cleaned;
}

/**
 * Unserialize a value without allowing PHP objects.
 *
 * Use it in place of unserialize() / maybe_unserialize() for data that may be
 * changed by users, to prevent PHP object injection.
 *
 * @since 2.8.199
 *
 * @param mixed $data Data that might be serialized.
 * @return mixed Unserialized data or original value if not serialized. False if the data contains PHP object.
 */
function geodir_safe_unserialize( $data ) {
	if ( ! is_string( $data ) || ! is_serialized( $data ) ) {
		return $data;
	}

	$data = trim( $data );

	if ( version_compare( PHP_VERSION, '7.0', '>=' ) ) {
		return @unserialize( $data, array( 'allowed_classes' => false ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_unserialize
	}

	// Older PHP versions don't support allowed_classes, so block serialized objects.
	if ( preg_match( '/(^|;|\{|\})\s*[OC]:\+?\d+:"/', $data ) ) {
		return false;
	}

	return @unserialize( $data ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_unserialize
}
