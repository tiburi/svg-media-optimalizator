<?php
/**
 * SVG optimization (compression), currentColor conversion and analysis.
 *
 * @package SVG_Media_Optimalizator
 */

defined( 'ABSPATH' ) || exit;

class SVGMO_Processor {

	/** Color values that are left untouched. */
	const KEEP_COLORS = array( 'none', 'transparent', 'currentcolor', 'inherit', 'initial', 'unset', 'context-fill', 'context-stroke' );

	/** Attributes whose numbers get rounded. */
	const NUMERIC_ATTRS = array(
		'd', 'points', 'transform', 'gradienttransform', 'patterntransform',
		'x', 'y', 'x1', 'y1', 'x2', 'y2', 'cx', 'cy', 'r', 'rx', 'ry', 'fx', 'fy',
		'width', 'height', 'stroke-width', 'stroke-dashoffset', 'stroke-dasharray',
	);

	/**
	 * Optimize (compress).
	 *
	 * @param string $svg  Sanitized SVG.
	 * @param array  $opts precision (int), remove_title_desc (bool).
	 * @return string|WP_Error
	 */
	public static function optimize( $svg, array $opts = array() ) {
		$opts = wp_parse_args(
			$opts,
			array(
				'precision'         => 3,
				'remove_title_desc' => false,
			)
		);

		$dom = SVGMO_Sanitizer::load( $svg );
		if ( is_wp_error( $dom ) ) {
			return $dom;
		}

		$xpath = new DOMXPath( $dom );
		$root  = $dom->documentElement;

		// 1. Comments.
		foreach ( iterator_to_array( $xpath->query( '//comment()' ) ) as $n ) {
			$n->parentNode->removeChild( $n );
		}

		// 2. Metadata and (optionally) title/desc.
		$drop = array( 'metadata' );
		if ( $opts['remove_title_desc'] ) {
			$drop[] = 'title';
			$drop[] = 'desc';
		}
		foreach ( iterator_to_array( $xpath->query( '//*' ) ) as $n ) {
			if ( ! $n->parentNode ) {
				continue;
			}
			$is_editor = $n->namespaceURI && in_array( $n->namespaceURI, SVGMO_Sanitizer::EDITOR_NAMESPACES, true );
			if ( $is_editor || in_array( strtolower( $n->localName ), $drop, true ) ) {
				$n->parentNode->removeChild( $n );
			}
		}

		// 3. Editor attributes, namespace declarations, redundant attributes.
		foreach ( iterator_to_array( $xpath->query( '//*' ) ) as $el ) {
			$remove = array();
			foreach ( $el->attributes as $attr ) {
				if ( $attr->namespaceURI && in_array( $attr->namespaceURI, SVGMO_Sanitizer::EDITOR_NAMESPACES, true ) ) {
					$remove[] = $attr;
					continue;
				}
				$name = strtolower( $attr->nodeName );
				if ( in_array( $name, array( 'data-name', 'enable-background', 'xml:space', 'version', 'baseprofile' ), true ) ) {
					$remove[] = $attr;
					continue;
				}
				// Empty attribute.
				if ( '' === trim( $attr->value ) && ! in_array( $name, array( 'class', 'id' ), true ) ) {
					$remove[] = $attr;
				}
			}
			foreach ( $remove as $attr ) {
				$el->removeAttributeNode( $attr );
			}
		}
		foreach ( SVGMO_Sanitizer::EDITOR_NAMESPACES as $ns ) {
			$prefix = $root->lookupPrefix( $ns );
			if ( $prefix ) {
				$root->removeAttributeNS( $ns, $prefix );
			}
		}
		// Keep the xlink namespace only if used.
		if ( 0 === $xpath->query( '//@*[namespace-uri()="' . SVGMO_Sanitizer::XLINK_NS . '"]' )->length ) {
			$prefix = $root->lookupPrefix( SVGMO_Sanitizer::XLINK_NS );
			if ( $prefix ) {
				$root->removeAttributeNS( SVGMO_Sanitizer::XLINK_NS, $prefix );
			}
		}

		// x/y on the root svg has no effect.
		foreach ( array( 'x', 'y' ) as $a ) {
			if ( preg_match( '/^\s*0(px)?\s*$/', $root->getAttribute( $a ) ) ) {
				$root->removeAttribute( $a );
			}
		}

		// 4. Round numbers, minify path data.
		$precision = max( 0, min( 8, (int) $opts['precision'] ) );
		foreach ( iterator_to_array( $xpath->query( '//*' ) ) as $el ) {
			foreach ( $el->attributes as $attr ) {
				$name = strtolower( $attr->nodeName );
				if ( ! in_array( $name, self::NUMERIC_ATTRS, true ) ) {
					continue;
				}
				// Rounding is harmless for unit values (width="100%"); path minification applies to d/points only.
				$val = self::round_numbers( $attr->value, $precision );
				if ( 'd' === $name ) {
					$val = self::minify_path( $val );
				} elseif ( 'points' === $name ) {
					$val = trim( preg_replace( '/[\s,]+/', ' ', $val ) );
					$val = preg_replace( '/ -/', '-', $val );
				} else {
					$val = trim( preg_replace( '/\s+/', ' ', $val ) );
				}
				$attr->value = $val;
			}
		}

		// 5. Remove empty groups / defs (repeatedly, since they can be nested).
		do {
			$removed = 0;
			foreach ( iterator_to_array( $xpath->query( '//*[local-name()="g" or local-name()="defs"]' ) ) as $el ) {
				if ( ! $el->hasChildNodes() || '' === trim( $el->textContent ) && 0 === $xpath->query( './*', $el )->length ) {
					if ( ! $el->hasAttribute( 'id' ) ) {
						$el->parentNode->removeChild( $el );
						$removed++;
					}
				}
			}
		} while ( $removed > 0 );

		// 6. Whitespace-only text nodes (except inside text elements).
		foreach ( iterator_to_array( $xpath->query( '//text()' ) ) as $t ) {
			$parent = strtolower( $t->parentNode->localName );
			if ( in_array( $parent, array( 'text', 'tspan', 'textpath', 'title', 'desc' ), true ) ) {
				continue;
			}
			if ( 'style' === $parent ) {
				$t->nodeValue = self::minify_css( self::round_numbers( $t->nodeValue, $precision ) );
				continue;
			}
			if ( '' === trim( $t->nodeValue ) ) {
				$t->parentNode->removeChild( $t );
			}
		}

		// 7. Minify style attributes.
		foreach ( iterator_to_array( $xpath->query( '//@style' ) ) as $attr ) {
			$css = self::minify_css( self::round_numbers( $attr->value, $precision ) );
			$css = trim( preg_replace( '/(^|;)\s*enable-background\s*:[^;]*/i', '$1', $css ), '; ' );
			$css = preg_replace( '/;{2,}/', ';', $css );
			if ( '' === $css ) {
				$attr->ownerElement->removeAttribute( 'style' );
			} else {
				$attr->value = rtrim( $css, ';' );
			}
		}

		// Defense in depth: the result always goes through the security sanitizer again.
		return SVGMO_Sanitizer::sanitize( SVGMO_Sanitizer::to_string( $dom ), true );
	}

	/**
	 * Round decimals in a string.
	 */
	private static function round_numbers( $str, $precision ) {
		return preg_replace_callback(
			'/-?(?:\d+\.\d+|\.\d+|\d+)(?:[eE][-+]?\d+)?/',
			function ( $m ) use ( $precision ) {
				$num = $m[0];
				if ( false === strpos( $num, '.' ) && false === stripos( $num, 'e' ) ) {
					return $num; // integer – unchanged.
				}
				$r   = round( (float) $num, $precision );
				$out = rtrim( rtrim( number_format( $r, $precision, '.', '' ), '0' ), '.' );
				if ( '-0' === $out || '' === $out ) {
					$out = '0';
				}
				return $out;
			},
			$str
		);
	}

	/**
	 * Minify path "d" data.
	 */
	private static function minify_path( $d ) {
		$d = preg_replace( '/[\s,]+/', ' ', trim( $d ) );
		$d = preg_replace( '/\s*([MmZzLlHhVvCcSsQqTtAa])\s*/', '$1', $d );
		$d = preg_replace( '/ -/', '-', $d );
		// Drop leading zero: 0.5 → .5 (only where not preceded by a digit/dot).
		$d = preg_replace( '/(^|[^\d.])0\.(\d)/', '$1.$2', $d );
		return $d;
	}

	/**
	 * Simple CSS minification.
	 */
	private static function minify_css( $css ) {
		$css = preg_replace( '#/\*.*?\*/#s', '', $css );
		$css = preg_replace( '/\s+/', ' ', $css );
		$css = preg_replace( '/\s*([{};:,>])\s*/', '$1', $css );
		$css = str_replace( ';}', '}', $css );
		return trim( $css );
	}

	/**
	 * Convert fill/stroke colors to currentColor.
	 *
	 * @param string $svg  SVG.
	 * @param array  $opts fill (bool), stroke (bool).
	 * @return string|WP_Error
	 */
	public static function to_current_color( $svg, array $opts = array() ) {
		$opts = wp_parse_args(
			$opts,
			array(
				'fill'   => true,
				'stroke' => true,
			)
		);
		$props = array();
		if ( $opts['fill'] ) {
			$props[] = 'fill';
		}
		if ( $opts['stroke'] ) {
			$props[] = 'stroke';
		}
		if ( empty( $props ) ) {
			return $svg;
		}

		$dom = SVGMO_Sanitizer::load( $svg );
		if ( is_wp_error( $dom ) ) {
			return $dom;
		}
		$xpath = new DOMXPath( $dom );
		$root  = $dom->documentElement;

		foreach ( iterator_to_array( $xpath->query( '//*' ) ) as $el ) {
			// Leave gradients, masks and clip paths alone (mask black/white matters).
			if ( self::inside( $el, array( 'mask', 'clippath', 'lineargradient', 'radialgradient', 'pattern', 'filter' ) ) ) {
				continue;
			}
			foreach ( $props as $p ) {
				if ( $el->hasAttribute( $p ) && self::is_color( $el->getAttribute( $p ) ) ) {
					$el->setAttribute( $p, 'currentColor' );
				}
			}
			if ( $el->hasAttribute( 'style' ) ) {
				$el->setAttribute( 'style', self::css_to_current_color( $el->getAttribute( 'style' ), $props ) );
			}
			if ( 'style' === strtolower( $el->localName ) ) {
				$css = self::css_to_current_color( $el->textContent, $props );
				while ( $el->firstChild ) {
					$el->removeChild( $el->firstChild );
				}
				$el->appendChild( $dom->createTextNode( $css ) );
			}
		}

		// If the root has no fill, make the default black currentColor too.
		if ( in_array( 'fill', $props, true ) && ! $root->hasAttribute( 'fill' ) ) {
			$root->setAttribute( 'fill', 'currentColor' );
		}

		return SVGMO_Sanitizer::sanitize( SVGMO_Sanitizer::to_string( $dom ), true );
	}

	/**
	 * Whether the value is a color (not none, url() or currentColor).
	 */
	private static function is_color( $value ) {
		$v = strtolower( trim( preg_replace( '/\s*!important\s*$/i', '', $value ) ) );
		if ( '' === $v || in_array( $v, self::KEEP_COLORS, true ) ) {
			return false;
		}
		if ( 0 === strpos( $v, 'url(' ) || 0 === strpos( $v, 'var(' ) ) {
			return false;
		}
		return true;
	}

	/**
	 * Replace colors in CSS declarations.
	 */
	private static function css_to_current_color( $css, array $props ) {
		$pattern = '/(^|[;{\s])(' . implode( '|', $props ) . ')\s*:\s*([^;}]+)/i';
		return preg_replace_callback(
			$pattern,
			function ( $m ) {
				if ( ! self::is_color( $m[3] ) ) {
					return $m[0];
				}
				$important = preg_match( '/!important/i', $m[3] ) ? ' !important' : '';
				return $m[1] . $m[2] . ':currentColor' . $important;
			},
			$css
		);
	}

	/**
	 * Whether the element is inside an ancestor of the given type.
	 */
	private static function inside( DOMElement $el, array $names ) {
		for ( $p = $el; $p && $p instanceof DOMElement; $p = $p->parentNode ) {
			if ( in_array( strtolower( $p->localName ), $names, true ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Analysis: dimensions and colors used.
	 *
	 * @param string $svg SVG.
	 * @return array width, height, colors (string[]), has_gradient (bool)
	 */
	public static function analyze( $svg ) {
		$out = array(
			'width'        => 0,
			'height'       => 0,
			'colors'       => array(),
			'has_gradient' => false,
		);
		$dom = SVGMO_Sanitizer::load( $svg );
		if ( is_wp_error( $dom ) ) {
			return $out;
		}
		$root = $dom->documentElement;

		list( $out['width'], $out['height'] ) = self::dimensions( $root );

		$colors = array();
		$xpath  = new DOMXPath( $dom );
		foreach ( $xpath->query( '//*' ) as $el ) {
			if ( self::inside( $el, array( 'mask', 'clippath' ) ) ) {
				continue;
			}
			foreach ( array( 'fill', 'stroke', 'stop-color' ) as $p ) {
				if ( $el->hasAttribute( $p ) ) {
					$colors[] = $el->getAttribute( $p );
				}
			}
			$css = $el->getAttribute( 'style' );
			if ( 'style' === strtolower( $el->localName ) ) {
				$css .= ';' . $el->textContent;
			}
			if ( $css && preg_match_all( '/(?:^|[;{\s])(?:fill|stroke|stop-color)\s*:\s*([^;}]+)/i', $css, $m ) ) {
				$colors = array_merge( $colors, $m[1] );
			}
			$n = strtolower( $el->localName );
			if ( 'lineargradient' === $n || 'radialgradient' === $n ) {
				$out['has_gradient'] = true;
			}
		}
		$clean = array();
		foreach ( $colors as $c ) {
			$c = strtolower( trim( preg_replace( '/\s*!important\s*$/i', '', $c ) ) );
			if ( self::is_color( $c ) ) {
				$clean[ $c ] = true;
			}
		}
		$out['colors'] = array_keys( $clean );
		return $out;
	}

	/**
	 * Width/height based on width/height attributes or viewBox.
	 */
	public static function dimensions( DOMElement $root ) {
		$w = self::length( $root->getAttribute( 'width' ) );
		$h = self::length( $root->getAttribute( 'height' ) );
		$vb = preg_split( '/[\s,]+/', trim( $root->getAttribute( 'viewBox' ) ) );
		if ( 4 === count( $vb ) && (float) $vb[2] > 0 && (float) $vb[3] > 0 ) {
			$vw = (float) $vb[2];
			$vh = (float) $vb[3];
			if ( ! $w && ! $h ) {
				$w = $vw;
				$h = $vh;
			} elseif ( $w && ! $h ) {
				$h = $w * $vh / $vw;
			} elseif ( $h && ! $w ) {
				$w = $h * $vw / $vh;
			}
		}
		return array( (int) round( $w ), (int) round( $h ) );
	}

	/**
	 * Length in px (% and unknown units count as 0).
	 */
	private static function length( $v ) {
		if ( ! preg_match( '/^\s*([\d.]+)\s*(px|pt|mm|cm|in)?\s*$/i', $v, $m ) ) {
			return 0;
		}
		$n    = (float) $m[1];
		$unit = isset( $m[2] ) ? strtolower( $m[2] ) : 'px';
		$mult = array(
			'px' => 1,
			'pt' => 4 / 3,
			'mm' => 96 / 25.4,
			'cm' => 96 / 2.54,
			'in' => 96,
		);
		return $n * ( $mult[ $unit ] ?? 1 );
	}
}
