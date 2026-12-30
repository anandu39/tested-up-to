<?php
/**
 * List table class.
 *
 * @package TestedUpTo
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'WP_List_Table' ) ) {
	require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
}

/**
 * The results table of the Tools > Tested Up To screen.
 *
 * Built on WordPress's own list table, so it looks and behaves like the
 * tables people already know: sortable column headers, a status filter above
 * the table, a search box and pagination. It only works on the stored scan
 * result it is given, so it never scans or makes a network request.
 *
 * The filtering and sorting live in static methods that take and return
 * plain arrays, so they can be tested without a page request.
 */
class WTUT_List_Table extends WP_List_Table {

	/**
	 * Columns that can be sorted, by their orderby value.
	 *
	 * @var string[]
	 */
	public const SORTABLE = array( 'plugin', 'version', 'tested_up_to', 'status', 'scope' );

	/**
	 * Result rows of the scan being shown.
	 *
	 * @var array[]
	 */
	private $rows = array();

	/**
	 * Target version of the scan being shown.
	 *
	 * @var string
	 */
	private $target = '';

	/**
	 * Whether a status filter or search is active.
	 *
	 * @var bool
	 */
	private $is_filtered = false;

	/**
	 * Constructor.
	 */
	public function __construct() {
		parent::__construct(
			array(
				'singular' => 'plugin',
				'plural'   => 'plugins',
				'ajax'     => false,
			)
		);
	}

	/**
	 * Give the table the scan result to show.
	 *
	 * @param array $result A scan result from WTUT_Scanner.
	 */
	public function set_result( array $result ): void {
		$this->rows   = isset( $result['plugins'] ) && is_array( $result['plugins'] ) ? array_values( $result['plugins'] ) : array();
		$this->target = isset( $result['target'] ) ? (string) $result['target'] : '';
	}

	/**
	 * Filter rows by status and by a search word.
	 *
	 * @param array[] $rows   Result rows.
	 * @param string  $status A status to keep, or an empty string for all.
	 * @param string  $search Text to look for in the plugin name and slug, or an empty string.
	 * @return array[] The rows that match, in their original order.
	 */
	public static function filter_rows( array $rows, string $status = '', string $search = '' ): array {
		$search = trim( $search );

		return array_values(
			array_filter(
				$rows,
				static function ( $row ) use ( $status, $search ) {
					if ( '' !== $status && ( $row['status'] ?? '' ) !== $status ) {
						return false;
					}

					if ( '' === $search ) {
						return true;
					}

					return false !== stripos( (string) ( $row['plugin'] ?? '' ), $search )
						|| false !== stripos( (string) ( $row['slug'] ?? '' ), $search );
				}
			)
		);
	}

	/**
	 * Sort rows.
	 *
	 * Without a column, the most urgent plugins come first. Equal values are
	 * always put in name order, so the order is stable between page loads.
	 *
	 * @param array[] $rows    Result rows.
	 * @param string  $orderby One of SORTABLE, or an empty string for the default order.
	 * @param string  $order   asc or desc. Ignored when there is no column.
	 * @return array[] Sorted rows.
	 */
	public static function sort_rows( array $rows, string $orderby = '', string $order = 'asc' ): array {
		$rank = array(
			WTUT_Checker::STATUS_AT_RISK  => 0,
			WTUT_Checker::STATUS_UNTESTED => 1,
			WTUT_Checker::STATUS_UNKNOWN  => 2,
			WTUT_Checker::STATUS_OK       => 3,
		);

		if ( ! in_array( $orderby, self::SORTABLE, true ) ) {
			$orderby = 'status';
			$order   = 'asc';
		}

		$direction = 'desc' === strtolower( $order ) ? -1 : 1;

		usort(
			$rows,
			static function ( $a, $b ) use ( $orderby, $direction, $rank ) {
				switch ( $orderby ) {
					case 'version':
						$result = version_compare( (string) ( $a['version'] ?? '' ), (string) ( $b['version'] ?? '' ) );
						break;
					case 'tested_up_to':
						// A plugin with no tested version sorts as version 0, so it comes first.
						$a_tested = (string) ( $a['tested_up_to'] ?? '' );
						$b_tested = (string) ( $b['tested_up_to'] ?? '' );

						if ( '' === $a_tested ) {
							$a_tested = '0';
						}

						if ( '' === $b_tested ) {
							$b_tested = '0';
						}

						$result = version_compare( $a_tested, $b_tested );
						break;
					case 'status':
						$result = ( $rank[ $a['status'] ?? '' ] ?? 2 ) <=> ( $rank[ $b['status'] ?? '' ] ?? 2 );
						break;
					case 'scope':
						$result = strcmp( (string) ( $a['scope'] ?? '' ), (string) ( $b['scope'] ?? '' ) );
						break;
					default:
						$result = strcasecmp( (string) ( $a['plugin'] ?? '' ), (string) ( $b['plugin'] ?? '' ) );
				}

				if ( 0 !== $result ) {
					return $result * $direction;
				}

				return strcasecmp( (string) ( $a['plugin'] ?? '' ), (string) ( $b['plugin'] ?? '' ) );
			}
		);

		return $rows;
	}

	/**
	 * Read the status filter from the request.
	 *
	 * @return string A known status, or an empty string.
	 */
	private function get_status_filter(): string {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only filter, compared with a fixed list.
		$status = isset( $_GET['status'] ) ? sanitize_key( wp_unslash( $_GET['status'] ) ) : '';

		return in_array(
			$status,
			array(
				WTUT_Checker::STATUS_OK,
				WTUT_Checker::STATUS_UNTESTED,
				WTUT_Checker::STATUS_AT_RISK,
				WTUT_Checker::STATUS_UNKNOWN,
			),
			true
		) ? $status : '';
	}

	/**
	 * Read the search word from the request.
	 *
	 * @return string Search text.
	 */
	private function get_search_term(): string {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only search.
		return isset( $_GET['s'] ) ? trim( sanitize_text_field( wp_unslash( $_GET['s'] ) ) ) : '';
	}

	/**
	 * Get the columns.
	 *
	 * @return string[] Column titles keyed by column name.
	 */
	public function get_columns(): array {
		return array(
			'plugin'       => __( 'Plugin', 'tested-up-to' ),
			'version'      => __( 'Version', 'tested-up-to' ),
			'tested_up_to' => __( 'Tested up to', 'tested-up-to' ),
			'status'       => __( 'Status', 'tested-up-to' ),
			'scope'        => __( 'Type', 'tested-up-to' ),
			'details'      => __( 'Details', 'tested-up-to' ),
		);
	}

	/**
	 * Get the sortable columns.
	 *
	 * @return array[] Sort settings keyed by column name.
	 */
	protected function get_sortable_columns(): array {
		return array(
			'plugin'       => array( 'plugin', false ),
			'version'      => array( 'version', false ),
			'tested_up_to' => array( 'tested_up_to', false ),
			'status'       => array( 'status', false ),
			'scope'        => array( 'scope', false ),
		);
	}

	/**
	 * Get the column that holds the row's main text.
	 *
	 * @return string Column name.
	 */
	protected function get_default_primary_column_name(): string {
		return 'plugin';
	}

	/**
	 * Get the status links shown above the table.
	 *
	 * Counts always describe the whole scan, not the current search.
	 *
	 * @return string[] Links keyed by view name.
	 */
	protected function get_views(): array {
		$counts  = WTUT_Scanner::count_by_status( array( 'plugins' => $this->rows ) );
		$current = $this->get_status_filter();
		$base    = WTUT_Admin::page_url();
		$views   = array();

		$views['all'] = $this->view_link( $base, __( 'All', 'tested-up-to' ), count( $this->rows ), '' === $current );

		foreach ( array( WTUT_Checker::STATUS_AT_RISK, WTUT_Checker::STATUS_UNTESTED, WTUT_Checker::STATUS_UNKNOWN, WTUT_Checker::STATUS_OK ) as $status ) {
			$views[ $status ] = $this->view_link(
				add_query_arg( 'status', $status, $base ),
				WTUT_Admin::status_label( $status ),
				$counts[ $status ],
				$current === $status
			);
		}

		return $views;
	}

	/**
	 * Build one status link.
	 *
	 * @param string $url     Link target.
	 * @param string $label   Link text.
	 * @param int    $count   Number of plugins.
	 * @param bool   $current Whether this is the active view.
	 * @return string Link HTML.
	 */
	private function view_link( string $url, string $label, int $count, bool $current ): string {
		return sprintf(
			'<a href="%1$s"%2$s>%3$s <span class="count">(%4$d)</span></a>',
			esc_url( $url ),
			$current ? ' class="current" aria-current="page"' : '',
			esc_html( $label ),
			$count
		);
	}

	/**
	 * Prepare the rows for display, using the request's filter, search, order and page.
	 */
	public function prepare_items(): void {
		$status = $this->get_status_filter();
		$search = $this->get_search_term();

		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only sorting, compared with fixed lists.
		$orderby = isset( $_GET['orderby'] ) ? sanitize_key( wp_unslash( $_GET['orderby'] ) ) : '';
		$order   = isset( $_GET['order'] ) && 'desc' === sanitize_key( wp_unslash( $_GET['order'] ) ) ? 'desc' : 'asc';
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		$this->is_filtered = '' !== $status || '' !== $search;

		$rows = self::sort_rows( self::filter_rows( $this->rows, $status, $search ), $orderby, $order );

		/**
		 * Filters how many plugins are shown on one page of the table.
		 *
		 * @param int $per_page Default 50.
		 */
		$per_page = max( 1, (int) apply_filters( 'wtut_per_page', 50 ) );
		$total    = count( $rows );
		$paged    = max( 1, (int) $this->get_pagenum() );

		$this->_column_headers = array( $this->get_columns(), array(), $this->get_sortable_columns(), $this->get_default_primary_column_name() );
		$this->items           = array_slice( $rows, ( $paged - 1 ) * $per_page, $per_page );

		$this->set_pagination_args(
			array(
				'total_items' => $total,
				'per_page'    => $per_page,
			)
		);
	}

	/**
	 * Print the status links, search box and table.
	 *
	 * Call prepare_items() first.
	 */
	public function render(): void {
		$status = $this->get_status_filter();

		$this->views();

		echo '<form method="get">';
		echo '<input type="hidden" name="page" value="' . esc_attr( WTUT_Admin::PAGE_SLUG ) . '" />';

		if ( '' !== $status ) {
			echo '<input type="hidden" name="status" value="' . esc_attr( $status ) . '" />';
		}

		$this->search_box( __( 'Search plugins', 'tested-up-to' ), 'wtut-search' );
		$this->display();
		echo '</form>';
	}

	/**
	 * Print the message shown when no rows match.
	 */
	public function no_items(): void {
		if ( $this->is_filtered ) {
			esc_html_e( 'No plugins match your filters.', 'tested-up-to' );

			return;
		}

		esc_html_e( 'No plugins were found.', 'tested-up-to' );
	}

	/**
	 * Get the plugin column.
	 *
	 * @param array $item Result row.
	 * @return string Cell HTML.
	 */
	protected function column_plugin( $item ): string {
		$html = '<strong>' . esc_html( (string) ( $item['plugin'] ?? '' ) ) . '</strong>';

		if ( isset( $item['slug'] ) && '' !== $item['slug'] ) {
			$html .= '<br /><span class="wtut-muted">' . esc_html( (string) $item['slug'] ) . '</span>';
		}

		return $html;
	}

	/**
	 * Get the tested-up-to column.
	 *
	 * @param array $item Result row.
	 * @return string Cell HTML.
	 */
	protected function column_tested_up_to( $item ): string {
		return isset( $item['tested_up_to'] ) && '' !== $item['tested_up_to']
			? esc_html( (string) $item['tested_up_to'] )
			: '&mdash;';
	}

	/**
	 * Get the status column.
	 *
	 * @param array $item Result row.
	 * @return string Cell HTML.
	 */
	protected function column_status( $item ): string {
		$status = isset( $item['status'] ) ? (string) $item['status'] : WTUT_Checker::STATUS_UNKNOWN;

		return '<span class="wtut-status wtut-status-' . esc_attr( $status ) . '">' . esc_html( WTUT_Admin::status_label( $status ) ) . '</span>';
	}

	/**
	 * Get the type column.
	 *
	 * @param array $item Result row.
	 * @return string Cell HTML.
	 */
	protected function column_scope( $item ): string {
		return esc_html( WTUT_Admin::scope_label( isset( $item['scope'] ) ? (string) $item['scope'] : '' ) );
	}

	/**
	 * Get the details column.
	 *
	 * @param array $item Result row.
	 * @return string Cell HTML.
	 */
	protected function column_details( $item ): string {
		return esc_html( WTUT_Admin::reason_text( (array) $item, $this->target ) );
	}

	/**
	 * Get any other column.
	 *
	 * @param array  $item        Result row.
	 * @param string $column_name Column name.
	 * @return string Cell HTML.
	 */
	protected function column_default( $item, $column_name ): string {
		return esc_html( (string) ( $item[ $column_name ] ?? '' ) );
	}
}
