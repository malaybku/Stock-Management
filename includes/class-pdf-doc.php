<?php
defined( 'ABSPATH' ) || exit;

/** TCPDF subclass with a shop header and page-numbered footer. Loaded only after tcpdf.php. */
class PSM_PDF_Doc extends TCPDF {

	/** @var array{shop:string,sub:string,footer:string} */
	public array $psm = array( 'shop' => '', 'sub' => '', 'footer' => '' );

	public function __construct( ...$args ) {
		parent::__construct( ...$args );
		$this->tcpdflink = false; // no library branding line on our documents.
	}

	public function Header() { // phpcs:ignore WordPress.NamingConventions.ValidFunctionName
		$this->SetY( 8 );
		$this->SetFont( 'dejavusans', 'B', 11 );
		$this->Cell( 0, 6, $this->psm['shop'], 0, 1, 'L' );
		$this->SetFont( 'dejavusans', '', 8 );
		$this->SetTextColor( 100, 100, 100 );
		$this->Cell( 0, 4, $this->psm['sub'], 0, 1, 'L' );
		$this->SetTextColor( 0, 0, 0 );
		$this->SetDrawColor( 200, 200, 200 );
		$this->Line( $this->getMargins()['left'], 20, $this->getPageWidth() - $this->getMargins()['right'], 20 );
	}

	public function Footer() { // phpcs:ignore WordPress.NamingConventions.ValidFunctionName
		$this->SetY( -12 );
		$this->SetFont( 'dejavusans', '', 7 );
		$this->SetTextColor( 100, 100, 100 );
		$this->Cell( 0, 4, $this->psm['footer'] . '   |   ' . $this->getAliasNumPage() . ' / ' . $this->getAliasNbPages(), 0, 0, 'C' );
	}
}
