<?php
/**
 * Uninstall Auto Tag Linker: remove its settings, cache and per-post flag.
 *
 * @package Auto_Tag_Linker
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

delete_option( 'auto_tag_linker_settings' );
delete_transient( 'auto_tag_linker_tags' );
delete_post_meta_by_key( '_disable_auto_linking' );
