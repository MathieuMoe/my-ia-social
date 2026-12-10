<?php
/**
 * Petit générateur de PDF (A4, Helvetica, rectangles, une image JPEG) : aucune bibliothèque externe.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MYIAS_PDF {

	const W = 595;
	const H = 842;

	/** Largeurs Helvetica (caractères 32 à 126), en millièmes. */
	const WIDTHS = '278 278 355 556 556 889 667 191 333 333 389 584 278 333 278 278 556 556 556 556 556 556 556 556 556 556 278 278 584 584 584 556 1015 667 667 722 722 667 611 778 722 278 500 667 556 833 722 778 667 778 722 667 611 722 667 944 667 667 611 278 278 278 469 556 333 556 556 500 556 556 278 556 556 222 222 500 222 833 556 556 556 556 333 500 278 556 500 722 500 500 500 334 260 334 584';

	private $pages = array();
	private $cur   = -1;
	private $image = null;
	private static $w = null;

	public function page() {
		$this->pages[] = '';
		$this->cur     = count( $this->pages ) - 1;
	}

	public function count() {
		return count( $this->pages );
	}

	/** Revient sur une page déjà écrite (pieds de page). */
	public function go( $i ) {
		$this->cur = $i;
	}

	/** Texte UTF-8 → Windows-1252 (les émojis et caractères absents sont retirés). */
	public static function enc( $s ) {
		$s = str_replace( array( "\xE2\x80\xAF", "\xC2\xA0", "\xE2\x88\x92" ), array( ' ', ' ', '-' ), (string) $s );
		$r = function_exists( 'iconv' ) ? @iconv( 'UTF-8', 'CP1252//IGNORE', $s ) : false; // phpcs:ignore WordPress.PHP.NoSilencedErrors
		if ( false === $r ) {
			$old = mb_substitute_character();
			mb_substitute_character( 'none' );
			$r = mb_convert_encoding( $s, 'Windows-1252', 'UTF-8' );
			mb_substitute_character( $old );
		}
		return trim( preg_replace( '/[\x00-\x1F]+/', ' ', $r ) );
	}

	/** Largeur d'un texte déjà converti. */
	private static function width_enc( $s, $size, $bold ) {
		if ( null === self::$w ) {
			self::$w = array_map( 'intval', explode( ' ', self::WIDTHS ) );
		}
		$t = 0;
		for ( $i = 0, $n = strlen( $s ); $i < $n; $i++ ) {
			$c  = ord( $s[ $i ] ) - 32;
			$t += isset( self::$w[ $c ] ) ? self::$w[ $c ] : 556;
		}
		return $t * $size / 1000 * ( $bold ? 1.07 : 1 );
	}

	private static function rgb( $hex ) {
		$hex = preg_match( '/^#?[0-9a-f]{6}$/i', (string) $hex ) ? ltrim( $hex, '#' ) : '1f2937';
		return sprintf( '%.3F %.3F %.3F', hexdec( substr( $hex, 0, 2 ) ) / 255, hexdec( substr( $hex, 2, 2 ) ) / 255, hexdec( substr( $hex, 4, 2 ) ) / 255 );
	}

	public function rect( $x, $y, $w, $h, $color ) {
		$this->pages[ $this->cur ] .= sprintf( "%s rg %.2F %.2F %.2F %.2F re f\n", self::rgb( $color ), $x, self::H - $y - $h, $w, $h );
	}

	/** Texte sur une ligne ; $max : coupé avec « … » ; $right : $x est le bord droit. */
	public function text( $x, $y, $s, $size = 10, $color = '1f2937', $bold = false, $max = 0, $right = false ) {
		$s = self::enc( $s );
		if ( $max && self::width_enc( $s, $size, $bold ) > $max ) {
			while ( '' !== $s && self::width_enc( $s . "\x85", $size, $bold ) > $max ) {
				$s = substr( $s, 0, -1 );
			}
			$s = rtrim( $s ) . "\x85";
		}
		if ( $right ) {
			$x -= self::width_enc( $s, $size, $bold );
		}
		$this->pages[ $this->cur ] .= sprintf( "BT %s rg /F%d %.1F Tf %.2F %.2F Td (%s) Tj ET\n", self::rgb( $color ), $bold ? 2 : 1, $size, $x, self::H - $y, strtr( $s, array( '\\' => '\\\\', '(' => '\\(', ')' => '\\)' ) ) );
	}

	/** Paragraphe : retourne la position sous la dernière ligne. */
	public function para( $x, $y, $s, $width, $size = 10, $color = '1f2937', $lines = 99 ) {
		$line = '';
		$all  = array();
		foreach ( preg_split( '/\s+/', self::enc( $s ) ) as $word ) {
			$try = '' === $line ? $word : $line . ' ' . $word;
			if ( '' !== $line && self::width_enc( $try, $size, false ) > $width ) {
				$all[] = $line;
				$line  = $word;
			} else {
				$line = $try;
			}
		}
		if ( '' !== $line ) {
			$all[] = $line;
		}
		if ( count( $all ) > $lines ) {
			$all                = array_slice( $all, 0, $lines );
			$all[ $lines - 1 ] .= "\x85";
		}
		foreach ( $all as $l ) {
			// Déjà converti : écrit tel quel.
			$this->pages[ $this->cur ] .= sprintf( "BT %s rg /F1 %.1F Tf %.2F %.2F Td (%s) Tj ET\n", self::rgb( $color ), $size, $x, self::H - $y, strtr( $l, array( '\\' => '\\\\', '(' => '\\(', ')' => '\\)' ) ) );
			$y += $size * 1.4;
		}
		return $y;
	}

	/** Logo (fichier image du site), converti en JPEG sur fond blanc. Retourne [largeur, hauteur] ou null. */
	public function load_image( $file, $max_w = 400 ) {
		if ( ! function_exists( 'imagecreatefromstring' ) || ! $file || ! is_readable( $file ) || filesize( $file ) > 8 * 1024 * 1024 ) {
			return null;
		}
		$im = @imagecreatefromstring( (string) file_get_contents( $file ) ); // phpcs:ignore
		if ( ! $im ) {
			return null;
		}
		$w  = imagesx( $im );
		$h  = imagesy( $im );
		$nw = min( $w, $max_w );
		$nh = max( 1, (int) round( $h * $nw / $w ) );
		$o  = imagecreatetruecolor( $nw, $nh );
		imagefill( $o, 0, 0, imagecolorallocate( $o, 255, 255, 255 ) );
		imagecopyresampled( $o, $im, 0, 0, 0, 0, $nw, $nh, $w, $h );
		ob_start();
		imagejpeg( $o, null, 88 );
		$this->image = array( 'data' => (string) ob_get_clean(), 'w' => $nw, 'h' => $nh );
		return array( $nw, $nh );
	}

	public function image( $x, $y, $w, $h ) {
		$this->pages[ $this->cur ] .= sprintf( "q %.2F 0 0 %.2F %.2F %.2F cm /I1 Do Q\n", $w, $h, $x, self::H - $y - $h );
	}

	public function output() {
		$obj    = array();
		$kids   = array();
		$n      = count( $this->pages );
		$first  = $this->image ? 6 : 5;
		$obj[1] = '<< /Type /Catalog /Pages 2 0 R >>';
		$font   = '<< /Type /Font /Subtype /Type1 /BaseFont /%s /Encoding /WinAnsiEncoding >>';
		$obj[3] = sprintf( $font, 'Helvetica' );
		$obj[4] = sprintf( $font, 'Helvetica-Bold' );
		$res    = '<< /Font << /F1 3 0 R /F2 4 0 R >>';
		if ( $this->image ) {
			$obj[5] = '<< /Type /XObject /Subtype /Image /Width ' . $this->image['w'] . ' /Height ' . $this->image['h'] . ' /ColorSpace /DeviceRGB /BitsPerComponent 8 /Filter /DCTDecode /Length ' . strlen( $this->image['data'] ) . " >>\nstream\n" . $this->image['data'] . "\nendstream";
			$res   .= ' /XObject << /I1 5 0 R >>';
		}
		$res .= ' >>';
		foreach ( $this->pages as $i => $c ) {
			$p             = $first + 2 * $i;
			$kids[]        = $p . ' 0 R';
			$obj[ $p ]     = '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 ' . self::W . ' ' . self::H . '] /Resources ' . $res . ' /Contents ' . ( $p + 1 ) . ' 0 R >>';
			$obj[ $p + 1 ] = '<< /Length ' . strlen( $c ) . " >>\nstream\n" . $c . 'endstream';
		}
		$obj[2] = '<< /Type /Pages /Kids [' . implode( ' ', $kids ) . '] /Count ' . $n . ' >>';
		ksort( $obj );
		$out = "%PDF-1.4\n%\xE2\xE3\xCF\xD3\n";
		$pos = array();
		foreach ( $obj as $k => $o ) {
			$pos[ $k ] = strlen( $out );
			$out      .= $k . " 0 obj\n" . $o . "\nendobj\n";
		}
		$x    = strlen( $out );
		$out .= "xref\n0 " . ( count( $obj ) + 1 ) . "\n0000000000 65535 f \n";
		foreach ( $pos as $p ) {
			$out .= sprintf( "%010d 00000 n \n", $p );
		}
		return $out . 'trailer << /Size ' . ( count( $obj ) + 1 ) . " /Root 1 0 R >>\nstartxref\n" . $x . "\n%%EOF";
	}
}
