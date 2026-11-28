<?php
/**
 * SVG security sanitizer.
 *
 * Wraps the bundled enshrined/svg-sanitize library (allowlist-based, actively
 * maintained) and adds a few strict pre-checks of its own.
 *
 * @package SVG_Media_Optimalizator
 */

defined( 'ABSPATH' ) || exit;

use SVGMO\Vendor\enshrined\svgSanitize\Sanitizer;

class SVGMO_Sanitizer {

	/** Editor namespaces – dropped by the optimizer. */
	const EDITOR_NAMESPACES = array(
		'http://www.inkscape.org/namespaces/inkscape',
		'http://sodipodi.sourceforge.net/DTD/sodipodi-0.dtd',
		'http://www.bohemiancoding.com/sketch/ns',
		'http://ns.adobe.com/AdobeIllustrator/10.0/',
		'http://ns.adobe.com/AdobeSVGViewerExtensions/3.0/',
		'http://ns.adobe.com/Graphs/1.0/',
		'http://ns.adobe.com/Variables/1.0/',
		'http://ns.adobe.com/SaveForWeb/1.0/',
		'http://ns.adobe.com/Extensibility/1.0/',
		'http://ns.adobe.com/Flows/1.0/',
		'http://ns.adobe.com/ImageReplacement/1.0/',
		'http://ns.adobe.com/GenericCustomNamespace/1.0/',
		'http://ns.adobe.com/XPath/1.0/',
		'http://www.serif.com/',
		'http://www.figma.com/figma/ns',
		'http://purl.org/dc/elements/1.1/',
		'http://creativecommons.org/ns#',
		'http://www.w3.org/1999/02/22-rdf-syntax-ns#',
	);

	const SVG_NS   = 'http://www.w3.org/2000/svg';
	const XLINK_NS = 'http://www.w3.org/1999/xlink';

	/**
	 * Sanitizes the SVG and returns the safe version.
	 *
	 * @param string $svg    Raw SVG.
	 * @param bool   $minify Collapse whitespace in the output.
	 * @return string|WP_Error
	 */
	public static function sanitize( $svg, $minify = false ) {
		$check = self::precheck( $svg );
		if ( is_wp_error( $check ) ) {
			return $check;
		}

		$sanitizer = new Sanitizer();
		$sanitizer->removeRemoteReferences( true );
		$sanitizer->minify( (bool) $minify );

		$clean = $sanitizer->sanitize( $svg );
		if ( false === $clean || '' === trim( (string) $clean ) ) {
			return new WP_Error( 'svgmo_parse', __( 'The SVG is not valid XML and could not be parsed.', 'svg-media-optimalizator' ) );
		}

		// Normalize: parse once more with our strict loader and drop the XML declaration.
		$dom = self::load( $clean );
		if ( is_wp_error( $dom ) ) {
			return $dom;
		}
		return self::to_string( $dom );
	}

	/**
	 * Strict checks before any parsing.
	 *
	 * @param string $svg Raw SVG.
	 * @return true|WP_Error
	 */
	private static function precheck( $svg ) {
		if ( ! is_string( $svg ) || '' === trim( $svg ) ) {
			return new WP_Error( 'svgmo_empty', __( 'The SVG file is empty.', 'svg-media-optimalizator' ) );
		}
		// Compressed (svgz) content is not allowed.
		if ( 0 === strpos( $svg, "\x1f\x8b" ) ) {
			return new WP_Error( 'svgmo_gzip', __( 'Compressed (svgz) files cannot be uploaded.', 'svg-media-optimalizator' ) );
		}
		// Entity definitions (XXE, "billion laughs") – reject immediately.
		if ( preg_match( '/<!ENTITY/i', $svg ) ) {
			return new WP_Error( 'svgmo_entity', __( 'The SVG contains an entity definition and was rejected for security reasons.', 'svg-media-optimalizator' ) );
		}
		return true;
	}

	/**
	 * Safely loads an (already sanitized) SVG string into a DOMDocument.
	 *
	 * @param string $svg SVG.
	 * @return DOMDocument|WP_Error
	 */
	public static function load( $svg ) {
		$check = self::precheck( $svg );
		if ( is_wp_error( $check ) ) {
			return $check;
		}

		// Strip BOM and DOCTYPE (including internal subset).
		$svg = preg_replace( '/^\xEF\xBB\xBF/', '', $svg );
		$svg = preg_replace( '/<!DOCTYPE[^>\[]*(\[[^\]]*\])?\s*>/is', '', $svg );

		$prev_errors = libxml_use_internal_errors( true );
		$dom         = new DOMDocument();

		$dom->preserveWhiteSpace = true; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase
		$dom->formatOutput       = false; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase
		$dom->resolveExternals   = false; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase
		$dom->substituteEntities = false; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase

		$loaded = $dom->loadXML( $svg, LIBXML_NONET );
		libxml_clear_errors();
		libxml_use_internal_errors( $prev_errors );

		if ( ! $loaded || ! $dom->documentElement ) { // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase
			return new WP_Error( 'svgmo_parse', __( 'The SVG is not valid XML and could not be parsed.', 'svg-media-optimalizator' ) );
		}
		if ( 'svg' !== strtolower( $dom->documentElement->localName ) ) { // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase
			return new WP_Error( 'svgmo_root', __( 'The root element of the file is not <svg>.', 'svg-media-optimalizator' ) );
		}

		return $dom;
	}

	/**
	 * DOM → string, without XML declaration.
	 *
	 * @param DOMDocument $dom Document.
	 * @return string
	 */
	public static function to_string( DOMDocument $dom ) {
		return $dom->saveXML( $dom->documentElement ); // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase
	}
}
