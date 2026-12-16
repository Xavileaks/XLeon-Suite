<?php
/** Local integration with the Elementor editor registration and frontend renderer. */
if ( PHP_SAPI !== 'cli' || empty( $argv[1] ) ) { exit( "Supply an isolated WordPress directory.\n" ); }
$suite = 'creativepear' === ( $argv[2] ?? '' ) ? 'build/creativepear-suite/creativepear-suite.php' : 'xleon-suite.php';
$enabled = 'off' !== ( $argv[3] ?? '' );
$GLOBALS['wp_filter']['option_active_plugins'][10][] = array( 'function' => static function() { return array( 'elementor/elementor.php' ); }, 'accepted_args' => 1 );
$GLOBALS['wp_filter']['pre_option_xw_settings'][10][] = array( 'function' => static function() use ( $enabled ) { return array( 'features' => array( 'elementor_table' => $enabled ? 1 : 0, 'elementor_wishlist' => 1 ) ); }, 'accepted_args' => 1 );
$GLOBALS['wp_filter']['pre_http_request'][10][] = array( 'function' => static function() { return new WP_Error( 'local_qa' ); }, 'accepted_args' => 1 );
require rtrim( $argv[1], '/\\' ) . '/wp-load.php';
if ( 'local' !== wp_get_environment_type() ) { exit( 'Local environment required.' ); }
require dirname( __DIR__ ) . '/' . $suite;

function table_check( $ok, $label ) {
    if ( ! $ok ) { throw new RuntimeException( $label ); }
    echo "PASS: $label\n";
}

function table_widget( $id, $settings ) {
    return new XW_Elementor_Table_Widget( array( 'id' => $id, 'elType' => 'widget', 'widgetType' => 'xw-table', 'settings' => $settings ), array() );
}

function table_html( $widget ) {
    ob_start();
    $widget->render_content();
    return ob_get_clean();
}

$groups = xw_get_feature_groups();
table_check( 0 === xw_get_default_settings()['features']['elementor_table'] && in_array( 'elementor_table', $groups['elementor']['features'], true ), 'Table starts off and is controlled from Elementor' );
table_check( xw_feature_enabled( 'elementor_wishlist' ) && in_array( 'elementor_wishlist', $groups['woocommerce']['features'], true ) && ! in_array( 'elementor_wishlist', $groups['elementor']['features'], true ), 'Wishlist moves to WooCommerce and uses the existing setting' );
// Match the responsive control expansion used by Elementor's post CSS parser.
Elementor\Plugin::$instance->breakpoints->set_responsive_control_duplication_mode( 'on' );
$widgets = Elementor\Plugin::$instance->widgets_manager->get_widget_types();
xw_register_elementor_table_assets();
if ( ! $enabled ) {
    table_check( ! isset( $widgets['xw-table'] ) && ! wp_style_is( 'xw-elementor-table', 'registered' ), 'disabled Table does not register its widget or CSS' );
    exit;
}

table_check( ! class_exists( 'WooCommerce' ) && isset( $widgets['xw-table'] ) && isset( Elementor\Plugin::$instance->elements_manager->get_categories()['xw-suite'] ), 'Elementor Free registers Table in the suite category without WooCommerce' );
table_check( wp_style_is( 'xw-elementor-table', 'registered' ) && ! wp_style_is( 'xw-elementor-table', 'enqueued' ) && array( 'xw-elementor-table' ) === $widgets['xw-table']->get_style_depends(), 'styles load only when the widget is used' );
$controls = $widgets['xw-table']->get_controls();
$new_table = $widgets['xw-table']->get_config()['custom']['settings'];
table_check( 'Lorem ipsum' === $new_table['column_1_heading'] && 'Dolor sit amet' === $new_table['column_2_heading'] && 'Lorem ipsum dolor sit amet' === $new_table['column_1_cells'][0]['text'], 'new tables inserted from the panel use lorem ipsum' );
table_check( in_array( $controls['column_2_heading']['default'], array( 'Warranty', 'Garantía' ), true ), 'previous tables keep their original fallback heading' );
table_check( isset( $controls['column_1_cells']['fields'], $controls['column_8_cells']['fields'] ) && ! $controls['column_1_cells']['prevent_empty'], 'each column has an independently editable cell list' );
$caption_control = $controls['caption'];
$heading_control = $controls['column_1_heading'];
$cell_control = $controls['column_1_cells']['fields']['text'];
table_check( 'xw_table_text' === $caption_control['type'] && false === $caption_control['show_formatting'], 'caption has an editable field without a formatting toolbar' );
table_check( 'xw_table_text' === $heading_control['type'] && 'xw_table_text' === $cell_control['type'] && ( $heading_control['show_formatting'] ?? true ) && ( $cell_control['show_formatting'] ?? true ), 'headers and cells keep the formatting toolbar' );
table_check( ! empty( $cell_control['show_image'] ) && empty( $heading_control['show_image'] ) && empty( $caption_control['show_image'] ) && 'media' === $controls['column_1_cells']['fields']['image']['type'], 'only cells offer the image picker with a native media setting' );
table_check( 'hidden' === $widgets['xw-table']->get_controls( 'column_1_head_align' )['type'] && 'hidden' === $widgets['xw-table']->get_controls( 'column_1_body_align' )['type'] && $widgets['xw-table']->get_controls( 'heading_alignment' ) && $widgets['xw-table']->get_controls( 'body_alignment' ), 'alignment controls are visible only in Style, with saved column alignment retained' );

$fit = table_widget( 'tableqa01', array(
    'column_count' => '2',
    'caption' => 'Products <&>',
    'column_1_heading' => 'xw-table-rich-v1:<b>Description</b> <u>and details</u>',
    'column_1_width_mobile' => 3,
    'column_1_cells' => array( array( 'text' => "Line 1\nLine 2" ), array( 'text' => 'Accessory' ) ),
    'column_2_heading' => 'Details',
    'column_2_cells' => array( array( 'text' => '<b>Plain text</b>' ) ),
    'heading_background' => '#F3F4FC',
    'striped_background' => '#E8EDF8',
    'column_2_body_align_mobile' => 'center',
    'narrow_layout_tablet' => 'scroll',
    'scroll_minimum_tablet' => 650,
    'narrow_layout_mobile' => 'fit',
    'body_alignment_mobile' => 'right',
    'image_width' => array( 'size' => 80, 'unit' => '%' ),
    'image_height_mobile' => array( 'size' => 45, 'unit' => 'px' ),
    'image_fit_mobile' => 'cover',
    'grid_lines' => 'both',
) );
$markup = table_html( $fit );
$document = new DOMDocument();
@$document->loadHTML( '<meta charset="utf-8">' . $markup );
$xpath = new DOMXPath( $document );
table_check( 2 === $xpath->query( '//thead/tr/th[@scope="col"]' )->length && 2 === $xpath->query( '//tbody/tr' )->length && '' === $xpath->evaluate( 'string(//tbody/tr[2]/td[2])' ), 'semantic headers and equal row widths with an incomplete column' );
table_check( str_contains( $markup, "Line 1\nLine 2" ) && str_contains( $markup, '&lt;b&gt;Plain text&lt;/b&gt;' ) && str_contains( $markup, 'Products &lt;&amp;&gt;' ), 'line breaks are preserved and table content is escaped' );
table_check( str_contains( $markup, 'calc(100% * var(--xw-table-weight-1, 2) / (var(--xw-table-weight-1, 2) + var(--xw-table-weight-2, 1)))' ) && ! str_contains( $markup, 'tabindex=' ), 'column widths use relative weights and fit layout does not add a focus stop' );
table_check( str_contains( $markup, '<b>Description</b> <u>and details</u>' ) && '<i>Text</i><br>' === XW_Elementor_Table_Text_Control::format( 'xw-table-rich-v1:<i class="example">Text</i><br><span></span>' ), 'rich text renders only its supported tags without attributes' );
$figma_metadata = '<span data-metadata="<!--(figmeta)dGVzdA==(/figmeta)-->"></span>';
$figma_buffer = '<span data-buffer="<!--(figma)' . str_repeat( 'dGVz', 14000 ) . '(/figma)-->"></span>';
$format = array( 'XW_Elementor_Table_Text_Control', 'format' );
table_check( 'Portable &amp; base stations' === $format( 'Portable ' . $figma_metadata . $figma_buffer . '& base stations' ), 'Figma metadata already saved as text is removed without losing the visible words' );
table_check( '<b>Warranty</b>' === $format( 'xw-table-rich-v1:' . esc_html( $figma_metadata ) . '<b>Warranty</b>' ) && '' === $format( $figma_buffer ), 'escaped Figma metadata is removed from formatted text and a metadata-only field stays empty' );
table_check( '&lt;span data-metadata=&quot;Example&quot;&gt;&lt;/span&gt;' === $format( '<span data-metadata="Example"></span>' ), 'unrelated literal text is still escaped and displayed' );

$image_table = table_widget( 'tableqa03', array(
    'column_count' => '1',
    'column_1_cells' => array(
        array( 'text' => 'xw-table-rich-v1:<b>Portable radio</b>', 'image' => array( 'url' => 'https://example.com/radio.jpg' ) ),
        array( 'image' => array( 'url' => 'https://example.com/station.jpg' ) ),
        array( 'text' => 'Text only', 'image' => array( 'url' => 'javascript:example()' ) ),
    ),
) );
@$document->loadHTML( '<meta charset="utf-8">' . table_html( $image_table ) );
$xpath = new DOMXPath( $document );
table_check( 'Portable radio' === $xpath->evaluate( 'string(//tbody/tr[1]/td//b)' ) && 'https://example.com/radio.jpg' === $xpath->evaluate( 'string(//tbody/tr[1]/td//img/@src)' ), 'a cell displays its formatted text and its image together' );
table_check( 'https://example.com/station.jpg' === $xpath->evaluate( 'string(//tbody/tr[2]/td//img/@src)' ) && 0 === $xpath->query( '//tbody/tr[3]/td//img' )->length, 'image-only cells work and invalid media URLs are ignored' );

$reordered = table_widget( 'tableqa04', array(
    'column_count' => '3',
    'column_order' => '3,3,7,2',
    'column_1_heading' => 'Category',
    'column_2_heading' => 'Warranty',
    'column_3_heading' => 'Image',
    'column_3_width' => 4,
    'column_3_cells' => array( array( 'image' => array( 'url' => 'https://example.com/radio.jpg' ) ) ),
) );
@$document->loadHTML( '<meta charset="utf-8">' . table_html( $reordered ) );
$xpath = new DOMXPath( $document );
table_check( 'Image' === $xpath->evaluate( 'string(//thead/tr/th[1])' ) && 'Warranty' === $xpath->evaluate( 'string(//thead/tr/th[2])' ) && 'Category' === $xpath->evaluate( 'string(//thead/tr/th[3])' ), 'saved column order ignores duplicates and missing or inactive columns' );
table_check( 'https://example.com/radio.jpg' === $xpath->evaluate( 'string(//tbody/tr[1]/td[1]//img/@src)' ) && str_contains( $xpath->evaluate( 'string(//col[1]/@style)' ), '100% * var(--xw-table-weight-3, 4)' ), 'images and relative widths stay with the reordered column' );

$scroll = table_widget( 'tableqa02', array( 'column_count' => '1', 'narrow_layout' => 'scroll', 'striped' => '', 'column_1_cells' => array(), 'column_2_heading' => 'Hidden', 'grid_lines' => 'none' ) );
$markup = table_html( $scroll );
table_check( str_contains( $markup, 'xw-table--scroll' ) && str_contains( $markup, 'data-scroll-label=' ) && ! str_contains( $markup, '<tbody>' ) && ! str_contains( $markup, 'Hidden' ) && ! str_contains( $markup, 'xw-table--striped' ), 'scroll layout provides a region label and hidden columns and empty cell lists stay hidden' );

Elementor\Core\Frontend\Performance::set_use_style_controls( true );
$css = new Elementor\Core\Files\CSS\Post( 0 );
$css->add_controls_stack_style_rules( $fit, $css->get_style_controls( $fit ), $fit->get_settings(), array( '{{WRAPPER}}' ), array( '#table-qa' ) );
$rules = preg_replace( '/\s+/', '', (string) $css->get_stylesheet() );
table_check( str_contains( $rules, '--xw-table-heading-bg:#F3F4FC' ) && str_contains( $rules, '--xw-table-even-bg:#E8EDF8' ) && str_contains( $rules, '#table-qa.xw-table__column-2{--xw-column-body-align:center;}' ), 'Elementor generates instance-specific header, alternating row and mobile column styles' );
table_check( str_contains( $rules, '--xw-table-min-width:var(--xw-table-scroll-width,520px)' ) && str_contains( $rules, '--xw-table-overflow-x:auto;' ) && str_contains( $rules, '--xw-table-overflow-x:clip;' ) && str_contains( $rules, '--xw-table-scroll-width:650px;' ) && str_contains( $rules, '--xw-table-weight-1:clamp(1,3,20);' ) && str_contains( $rules, '--xw-table-body-align:right;' ), 'Elementor generates separate responsive scroll, fit, width and alignment rules' );
table_check( str_contains( $rules, '.xw-table-cell-imageimg{width:80%;' ) && str_contains( $rules, '.xw-table-cell-imageimg{height:45px;object-fit:cover;' ), 'Elementor generates desktop and mobile styles for all cell images' );
