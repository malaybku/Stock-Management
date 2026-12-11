<?php
defined( 'ABSPATH' ) || exit;

/** Builds PDF documents (tables) with the bundled TCPDF. Also used for the daily e-mail report attachment. */
class PSM_PDF {

	const MAX_ROWS = 3000;

	/**
	 * One table as a PDF.
	 *
	 * @param array $result {title, columns[{key,label,type,sum}], rows[], totals[], note}
	 * @param array $meta   {shop, sub, footer, range}
	 * @return string PDF binary
	 */
	public static function table( array $result, array $meta ): string {
		return self::sections( $meta, array( array( 'title' => (string) $result['title'], 'subtitle' => (string) ( $meta['range'] ?? '' ), 'result' => $result ) ), count( $result['columns'] ) > 6 );
	}

	/**
	 * A document made of several blocks. A block is either
	 *  - {title, kv: [label => value]}      a two-column summary, or
	 *  - {title, result: {columns, rows..}}  a table.
	 */
	public static function sections( array $meta, array $blocks, bool $landscape = false ): string {
		$prev = error_reporting( E_ALL & ~E_DEPRECATED & ~E_NOTICE & ~E_WARNING ); // third-party library: keep notices out of the PDF stream.
		try {
			if ( ! class_exists( 'TCPDF', false ) ) {
				require_once PSM_PATH . 'includes/vendor/tcpdf/tcpdf.php';
			}
			require_once PSM_PATH . 'includes/class-pdf-doc.php';

			$pdf      = new PSM_PDF_Doc( $landscape ? 'L' : 'P', 'mm', 'A4', true, 'UTF-8', false );
			$pdf->psm = array(
				'shop'   => (string) ( $meta['shop'] ?? '' ),
				'sub'    => (string) ( $meta['sub'] ?? '' ),
				'footer' => (string) ( $meta['footer'] ?? '' ),
			);
			$pdf->SetCreator( 'Product Stock Management System' );
			$pdf->SetTitle( (string) ( $blocks[0]['title'] ?? 'Report' ) );
			$pdf->SetMargins( 10, 24, 10 );
			$pdf->SetAutoPageBreak( true, 16 );
			$pdf->setPrintHeader( true );
			$pdf->setPrintFooter( true );
			$pdf->AddPage();

			foreach ( $blocks as $i => $b ) {
				if ( $i > 0 ) {
					$pdf->Ln( 5 );
				}
				$pdf->SetFont( 'dejavusans', 'B', $i ? 11 : 13 );
				$pdf->Cell( 0, 7, (string) $b['title'], 0, 1 );
				if ( ! empty( $b['subtitle'] ) ) {
					$pdf->SetFont( 'dejavusans', '', 8 );
					$pdf->Cell( 0, 5, (string) $b['subtitle'], 0, 1 );
				}
				$pdf->Ln( 1 );
				$pdf->SetFont( 'dejavusans', '', $landscape ? 7 : 8 );

				if ( isset( $b['kv'] ) ) {
					$pdf->writeHTML( self::html_kv( $b['kv'] ), true, false, true, false, '' );
					continue;
				}
				$res = $b['result'];
				$pdf->writeHTML( self::html_table( $res, $landscape ), true, false, true, false, '' );
				if ( count( $res['rows'] ) > self::MAX_ROWS ) {
					$pdf->SetFont( 'dejavusans', 'I', 7 );
					$pdf->Cell( 0, 4, 'Showing the first ' . self::MAX_ROWS . ' rows. Export CSV or Excel for the full data.', 0, 1 );
				}
				if ( ! empty( $res['note'] ) ) {
					$pdf->SetFont( 'dejavusans', 'I', 7 );
					$pdf->MultiCell( 0, 4, (string) $res['note'], 0, 'L' );
				}
			}
			return $pdf->Output( 'report.pdf', 'S' );
		} finally {
			error_reporting( $prev );
		}
	}

	private static function html_kv( array $kv ): string {
		$e    = static fn( $v ) => htmlspecialchars( (string) $v, ENT_QUOTES, 'UTF-8' );
		$html = '<table border="0.3" cellpadding="3" cellspacing="0" width="100%"><tbody>';
		foreach ( $kv as $k => $v ) {
			$html .= '<tr><td width="60%" style="background-color:#f3f4f6;">' . $e( $k ) . '</td><td width="40%" align="right"><b>' . $e( $v ) . '</b></td></tr>';
		}
		return $html . '</tbody></table>';
	}

	private static function html_table( array $result, bool $land ): string {
		$cols = $result['columns'];
		$num  = array( 'qty', 'money', 'int', 'pct' );

		// Column widths: numbers get 1 share, text 2 shares, product-like text 3.
		$weights = array();
		foreach ( $cols as $c ) {
			$w = in_array( $c['type'], $num, true ) ? 1.0 : 2.0;
			if ( in_array( $c['key'], array( 'name', 'product_name', 'description', 'notes' ), true ) ) {
				$w = 3.2;
			}
			$weights[] = $w;
		}
		$sum = array_sum( $weights ) ?: 1;

		$e    = static fn( $v ) => htmlspecialchars( (string) $v, ENT_QUOTES, 'UTF-8' );
		$html = '<table border="0.3" cellpadding="2.5" cellspacing="0" width="100%"><thead><tr style="background-color:#e8eaf6;">';
		foreach ( $cols as $i => $c ) {
			$html .= '<th width="' . round( $weights[ $i ] / $sum * 100, 2 ) . '%" align="' . ( in_array( $c['type'], $num, true ) ? 'right' : 'left' ) . '"><b>' . $e( $c['label'] ) . '</b></th>';
		}
		$html .= '</tr></thead><tbody>';

		foreach ( array_slice( $result['rows'], 0, self::MAX_ROWS ) as $row ) {
			$html .= '<tr>';
			foreach ( $cols as $c ) {
				$html .= '<td align="' . ( in_array( $c['type'], $num, true ) ? 'right' : 'left' ) . '">' . $e( PSM_Reports::format( $row[ $c['key'] ] ?? '', $c['type'] ) ) . '</td>';
			}
			$html .= '</tr>';
		}
		if ( ! $result['rows'] ) {
			$html .= '<tr><td colspan="' . count( $cols ) . '" align="center">No data</td></tr>';
		}
		if ( $result['rows'] && ! empty( $result['totals'] ) ) {
			$html .= '<tr style="background-color:#f3f4f6;">';
			foreach ( $cols as $i => $c ) {
				$cell  = isset( $result['totals'][ $c['key'] ] ) ? PSM_Reports::format( $result['totals'][ $c['key'] ], $c['type'] ) : ( 0 === $i ? 'Total' : '' );
				$html .= '<td align="' . ( in_array( $c['type'], $num, true ) ? 'right' : 'left' ) . '"><b>' . $e( $cell ) . '</b></td>';
			}
			$html .= '</tr>';
		}
		return $html . '</tbody></table>';
	}
}
