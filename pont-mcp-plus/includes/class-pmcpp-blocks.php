<?php
/**
 * Conversion HTML / Markdown → blocs Gutenberg, pour que les textes rédigés par Claude
 * soient directement éditables bloc par bloc dans l'éditeur.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class PMCPP_Blocks {

	/** Prépare un contenu selon son format : blocks (tel quel), html ou markdown. */
	public static function prepare( $content, $format = 'html' ) {
		$content = (string) $content;
		if ( 'blocks' === $format || has_blocks( $content ) ) {
			return $content;
		}
		if ( 'markdown' === $format ) {
			$content = self::markdown_to_html( $content );
		}
		return self::html_to_blocks( $content );
	}

	public static function html_to_blocks( $html ) {
		$html = trim( $html );
		if ( '' === $html ) {
			return '';
		}
		if ( ! class_exists( 'DOMDocument' ) ) {
			return $html;
		}
		$doc  = new DOMDocument();
		$prev = libxml_use_internal_errors( true );
		$doc->loadHTML( '<?xml encoding="utf-8"?><div id="pmcpp-root">' . $html . '</div>', LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD );
		libxml_clear_errors();
		libxml_use_internal_errors( $prev );
		$root = $doc->getElementById( 'pmcpp-root' );
		if ( ! $root ) {
			return $html;
		}
		$out    = array();
		$inline = '';
		foreach ( iterator_to_array( $root->childNodes ) as $node ) {
			$tag = XML_ELEMENT_NODE === $node->nodeType ? strtolower( $node->nodeName ) : '';
			$is_block = in_array( $tag, array( 'p', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'ul', 'ol', 'blockquote', 'figure', 'img', 'hr', 'table', 'pre', 'div', 'iframe' ), true );
			if ( ! $is_block ) {
				$inline .= $doc->saveHTML( $node );
				continue;
			}
			if ( '' !== trim( $inline ) ) {
				$out[] = self::wrap( 'paragraph', array(), '<p>' . trim( $inline ) . '</p>' );
			}
			$inline = '';
			$outer  = $doc->saveHTML( $node );
			switch ( $tag ) {
				case 'p':
					$out[] = self::wrap( 'paragraph', array(), $outer );
					break;
				case 'h1':
				case 'h2':
				case 'h3':
				case 'h4':
				case 'h5':
				case 'h6':
					$level = (int) substr( $tag, 1 );
					$level = 1 === $level ? 2 : $level;
					$inner = self::inner( $doc, $node );
					$out[] = self::wrap( 'heading', 2 === $level ? array() : array( 'level' => $level ), '<h' . $level . '>' . $inner . '</h' . $level . '>' );
					break;
				case 'ul':
				case 'ol':
					$out[] = self::wrap( 'list', 'ol' === $tag ? array( 'ordered' => true ) : array(), $outer );
					break;
				case 'blockquote':
					$inner = trim( self::inner( $doc, $node ) );
					if ( false === stripos( $inner, '<p' ) ) {
						$inner = '<p>' . $inner . '</p>';
					}
					$out[] = self::wrap( 'quote', array(), '<blockquote class="wp-block-quote">' . $inner . '</blockquote>' );
					break;
				case 'img':
					$out[] = self::wrap( 'image', array(), '<figure class="wp-block-image">' . $outer . '</figure>' );
					break;
				case 'figure':
					$out[] = self::wrap( 'image', array(), preg_replace( '/^<figure(?![^>]*class=)/', '<figure class="wp-block-image"', $outer ) );
					break;
				case 'hr':
					$out[] = self::wrap( 'separator', array(), '<hr class="wp-block-separator"/>' );
					break;
				case 'table':
					$out[] = self::wrap( 'table', array(), '<figure class="wp-block-table">' . $outer . '</figure>' );
					break;
				case 'pre':
					$out[] = self::wrap( 'preformatted', array(), preg_replace( '/^<pre(?![^>]*class=)/', '<pre class="wp-block-preformatted"', $outer ) );
					break;
				default:
					$out[] = self::wrap( 'html', array(), $outer );
			}
		}
		if ( '' !== trim( $inline ) ) {
			$out[] = self::wrap( 'paragraph', array(), '<p>' . trim( $inline ) . '</p>' );
		}
		return implode( "\n\n", $out );
	}

	private static function inner( DOMDocument $doc, DOMNode $node ) {
		$html = '';
		foreach ( $node->childNodes as $child ) {
			$html .= $doc->saveHTML( $child );
		}
		return $html;
	}

	private static function wrap( $name, array $attrs, $html ) {
		$json = $attrs ? ' ' . wp_json_encode( $attrs ) : '';
		return '<!-- wp:' . $name . $json . " -->\n" . trim( $html ) . "\n<!-- /wp:" . $name . ' -->';
	}

	/** Convertisseur Markdown simple (titres, listes, citations, gras, italique, liens, images, séparateurs). */
	public static function markdown_to_html( $md ) {
		$lines  = preg_split( '/\r\n|\r|\n/', (string) $md );
		$html   = array();
		$para   = array();
		$list   = null;
		$items  = array();
		$quote  = array();
		$flush_para = function () use ( &$para, &$html ) {
			if ( $para ) {
				$html[] = '<p>' . PMCPP_Blocks::md_inline( implode( ' ', $para ) ) . '</p>';
				$para   = array();
			}
		};
		$flush_list = function () use ( &$list, &$items, &$html ) {
			if ( $list ) {
				$html[] = '<' . $list . '>' . implode( '', array_map( function ( $i ) {
					return '<li>' . PMCPP_Blocks::md_inline( $i ) . '</li>';
				}, $items ) ) . '</' . $list . '>';
				$list   = null;
				$items  = array();
			}
		};
		$flush_quote = function () use ( &$quote, &$html ) {
			if ( $quote ) {
				$html[] = '<blockquote><p>' . PMCPP_Blocks::md_inline( implode( ' ', $quote ) ) . '</p></blockquote>';
				$quote  = array();
			}
		};
		foreach ( $lines as $line ) {
			$t = rtrim( $line );
			if ( '' === trim( $t ) ) {
				$flush_para();
				$flush_list();
				$flush_quote();
				continue;
			}
			if ( preg_match( '/^(#{1,6})\s+(.*)$/', $t, $m ) ) {
				$flush_para();
				$flush_list();
				$flush_quote();
				$l      = strlen( $m[1] );
				$html[] = '<h' . $l . '>' . self::md_inline( trim( $m[2], " #" ) ) . '</h' . $l . '>';
			} elseif ( preg_match( '/^\s*([-*_])(\s*\1){2,}\s*$/', $t ) ) {
				$flush_para();
				$flush_list();
				$flush_quote();
				$html[] = '<hr>';
			} elseif ( preg_match( '/^\s*[-*+]\s+(.*)$/', $t, $m ) ) {
				$flush_para();
				$flush_quote();
				if ( 'ul' !== $list ) {
					$flush_list();
					$list = 'ul';
				}
				$items[] = $m[1];
			} elseif ( preg_match( '/^\s*\d+[.)]\s+(.*)$/', $t, $m ) ) {
				$flush_para();
				$flush_quote();
				if ( 'ol' !== $list ) {
					$flush_list();
					$list = 'ol';
				}
				$items[] = $m[1];
			} elseif ( preg_match( '/^>\s?(.*)$/', $t, $m ) ) {
				$flush_para();
				$flush_list();
				$quote[] = $m[1];
			} elseif ( preg_match( '/^!\[([^\]]*)\]\(([^)\s]+)\)\s*$/', trim( $t ), $m ) ) {
				$flush_para();
				$flush_list();
				$flush_quote();
				$html[] = '<figure><img src="' . esc_url( $m[2] ) . '" alt="' . esc_attr( $m[1] ) . '"/></figure>';
			} else {
				$flush_list();
				$flush_quote();
				$para[] = trim( $t );
			}
		}
		$flush_para();
		$flush_list();
		$flush_quote();
		return implode( "\n", $html );
	}

	public static function md_inline( $text ) {
		$text = esc_html( $text );
		$text = preg_replace_callback( '/!\[([^\]]*)\]\(([^)\s]+)\)/', function ( $m ) {
			return '<img src="' . esc_url( html_entity_decode( $m[2] ) ) . '" alt="' . $m[1] . '"/>';
		}, $text );
		$text = preg_replace_callback( '/\[([^\]]+)\]\(([^)\s]+)\)/', function ( $m ) {
			return '<a href="' . esc_url( html_entity_decode( $m[2] ) ) . '">' . $m[1] . '</a>';
		}, $text );
		$text = preg_replace( '/\*\*(.+?)\*\*|__(.+?)__/', '<strong>$1$2</strong>', $text );
		$text = preg_replace( '/(?<![*\w])\*(?!\s)(.+?)(?<!\s)\*(?!\*)|(?<![\w_])_(?!\s)(.+?)(?<!\s)_(?![\w_])/', '<em>$1$2</em>', $text );
		$text = preg_replace( '/`([^`]+)`/', '<code>$1</code>', $text );
		return $text;
	}
}
