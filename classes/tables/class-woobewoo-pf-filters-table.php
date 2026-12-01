<?php
/**
 * Product Filter by WBW - TableFiltersWpf Class
 *
 * @version 3.4.0
 *
 * @author woobewoo
 */

defined( 'ABSPATH' ) || exit;

class WooBeWoo_PF_Filters_Table extends WooBeWoo_PF_Table {

	/**
	 * Constructor.
	 */
	public function __construct() {
		$this->_table = '@__filters';
		$this->_id    = 'id';
		$this->_alias = 'wpf_filters';
		// title and setting_data are escaped by the model; meta_keys comes from block settings unescaped.
		$this->_escapeFields = array( 'meta_keys' );
		$this->_addField( 'id', 'text', 'int' )
			->_addField( 'title', 'text', 'varchar' )
			->_addField( 'setting_data', 'text', 'text' )
			->_addField( 'meta_keys', 'text', 'text' );
	}
}
