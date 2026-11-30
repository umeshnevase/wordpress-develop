<?php

/**
 * @group admin
 *
 * @covers WP_Terms_List_Table
 */
class Tests_Admin_WpTermsListTable extends WP_UnitTestCase {

	/**
	 * List table.
	 *
	 * @var WP_Terms_List_Table $terms_list_table
	 */
	private $terms_list_table;

	private static $admin_id;
	private static $author_id;
	private static $term_object;

	const CATEGORY_TAXONOMY = 'category';

	public static function set_up_before_class() {
		parent::set_up_before_class();

		self::$admin_id  = self::factory()->user->create( array( 'role' => 'administrator' ) );
		self::$author_id = self::factory()->user->create( array( 'role' => 'author' ) );

		self::$term_object = self::factory()->term->create_and_get( array( 'taxonomy' => self::CATEGORY_TAXONOMY ) );

		require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
		require_once ABSPATH . 'wp-admin/includes/class-wp-terms-list-table.php';
	}

	public function set_up() {
		parent::set_up();

		$this->terms_list_table = new WP_Terms_List_Table();
	}

	/**
	 * Call an inaccessible (private or protected) method.
	 *
	 * @param object|string $instance    Object instance or class string to call the method of.
	 * @param string        $method_name Name of the method to call.
	 * @param array         $args        Optional. Array of arguments to pass to the method.
	 * @return mixed Return value of the method call.
	 * @throws ReflectionException If the object could not be reflected upon.
	 */
	private function call_inaccessible_method( $instance, $method_name, $args = array() ) {
		$method = ( new ReflectionClass( $instance ) )->getMethod( $method_name );
		if ( PHP_VERSION_ID < 80100 ) {
			$method->setAccessible( true );
		}
		return $method->invokeArgs( $instance, $args );
	}

	/**
	 * @covers WP_Terms_List_Table::handle_row_actions()
	 *
	 * @ticket 59336
	 */
	public function test_handle_row_actions_as_author() {
		wp_set_current_user( self::$author_id );

		$actions = $this->call_inaccessible_method( $this->terms_list_table, 'handle_row_actions', array( self::$term_object, 'title', 'title' ) );

		$this->assertStringContainsString( '<div class="row-actions">', $actions, 'Row actions should be displayed.' );
		$this->assertStringContainsString( 'View', $actions, 'View action should be displayed to the author.' );
		$this->assertStringNotContainsString( 'Edit', $actions, 'Edit action should not be displayed to the author.' );
		$this->assertStringNotContainsString( 'Delete', $actions, 'Delete action should not be displayed to the author.' );
	}

	/**
	 * @covers WP_Terms_List_Table::handle_row_actions()
	 *
	 * @ticket 59336
	 */
	public function test_handle_row_actions_as_admin() {
		wp_set_current_user( self::$admin_id );

		$actions = $this->call_inaccessible_method( $this->terms_list_table, 'handle_row_actions', array( self::$term_object, 'title', 'title' ) );

		$this->assertStringContainsString( '<div class="row-actions">', $actions, 'Row actions should be displayed.' );
		$this->assertStringContainsString( 'View', $actions, 'View action should be displayed to the admin.' );
		$this->assertStringContainsString( 'Edit', $actions, 'Edit action should be displayed to the admin.' );
		$this->assertStringContainsString( 'Delete', $actions, 'Delete action should be displayed to the admin.' );
		$this->assertStringContainsString( admin_url( 'term.php' ), $actions, 'Edit term link should be displayed to the admin.' );
	}

	/**
	 * Gets the markup of a table navigation region.
	 *
	 * @param WP_Terms_List_Table $table List table to render the region of.
	 * @param string              $which Which region to render, 'top' or 'bottom'.
	 * @return string The rendered markup.
	 */
	private function get_tablenav_markup( $table, $which ) {
		ob_start();
		$this->call_inaccessible_method( $table, 'display_tablenav', array( $which ) );
		return ob_get_clean();
	}

	/**
	 * Creates a list table for the Tags screen, as `edit-tags.php` does.
	 *
	 * @return WP_Terms_List_Table The list table.
	 */
	private function create_tags_list_table() {
		return new WP_Terms_List_Table( array( 'screen' => 'edit-post_tag' ) );
	}

	/**
	 * Gets whether the markup contains a table navigation region with the `hidden` class.
	 *
	 * @param string $markup The markup to search.
	 * @param string $which  The region to look for, 'top' or 'bottom'.
	 * @return bool|null Whether the region is hidden, or null if the region is not in the markup.
	 */
	private function is_tablenav_hidden( $markup, $which ) {
		$processor = new WP_HTML_Tag_Processor( $markup );

		if ( ! $processor->next_tag(
			array(
				'tag_name'   => 'DIV',
				'class_name' => $which,
			)
		) ) {
			return null;
		}

		return $processor->has_class( 'hidden' );
	}

	/**
	 * The bottom navigation must exist when there are no terms, so it is available
	 * once the first term is added without reloading the page.
	 *
	 * @covers WP_Terms_List_Table::should_display_empty_bottom_tablenav
	 * @covers WP_List_Table::display_tablenav
	 *
	 * @ticket 66845
	 */
	public function test_display_tablenav_renders_hidden_bottom_navigation_when_there_are_no_terms() {
		wp_set_current_user( self::$admin_id );

		$markup = $this->get_tablenav_markup( $this->create_tags_list_table(), 'bottom' );

		$this->assertTrue( $this->is_tablenav_hidden( $markup, 'bottom' ), 'The bottom navigation should be rendered, hidden, when there are no terms.' );
		$this->assertStringContainsString( 'id="bulk-action-selector-bottom"', $markup, 'The bottom bulk actions should be rendered so they can be revealed.' );
	}

	/**
	 * @covers WP_Terms_List_Table::should_display_empty_bottom_tablenav
	 * @covers WP_List_Table::display_tablenav
	 *
	 * @ticket 66845
	 */
	public function test_display_tablenav_renders_visible_bottom_navigation_when_there_are_terms() {
		wp_set_current_user( self::$admin_id );

		$table        = $this->create_tags_list_table();
		$table->items = array( self::$term_object );
		$table->set_pagination_args(
			array(
				'total_items' => 1,
				'per_page'    => 20,
			)
		);

		$markup = $this->get_tablenav_markup( $table, 'bottom' );

		$this->assertFalse( $this->is_tablenav_hidden( $markup, 'bottom' ), 'The bottom navigation should be visible when there are terms.' );
		$this->assertStringContainsString( 'id="bulk-action-selector-bottom"', $markup, 'The bottom bulk actions should be rendered.' );
	}

	/**
	 * @covers WP_List_Table::display_tablenav
	 *
	 * @ticket 66845
	 */
	public function test_display_tablenav_does_not_hide_top_navigation_when_there_are_no_terms() {
		wp_set_current_user( self::$admin_id );

		$markup = $this->get_tablenav_markup( $this->create_tags_list_table(), 'top' );

		$this->assertFalse( $this->is_tablenav_hidden( $markup, 'top' ), 'The top navigation container should not be hidden.' );
		$this->assertStringContainsString( 'id="bulk-action-selector-top"', $markup, 'The top bulk actions should be rendered.' );
	}
}
