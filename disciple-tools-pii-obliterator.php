<?php
/**
 *Plugin Name: Disciple.Tools - PII Obliterator
 * Plugin URI: https://github.com/DiscipleTools/disciple-tools-pii-obliterator
 * Description: Small utility to obscure all names, phone numbers, addresses, email addresses in the database. This is only intended for local development databased. Do not use this on live databases. Highly destructive.
 * Version:  0.4.0
 * Author URI: https://github.com/DiscipleTools
 * GitHub Plugin URI: https://github.com/DiscipleTools/disciple-tools-pii-obliterator
 * Requires at least: 4.7.0
 * (Requires 4.7+ because of the integration of the REST API at 4.7 and the security requirements of this milestone version.)
 * Tested up to: 5.5
 *
 * @package Disciple_Tools
 * @link    https://github.com/DiscipleTools
 * @license GPL-2.0 or later
 *          https://www.gnu.org/licenses/gpl-2.0.html
 */

if ( !defined( 'ABSPATH' ) ){
    exit;
} // Exit if accessed directly
use YahnisElsts\PluginUpdateChecker\v5\PucFactory;

add_action( 'after_setup_theme', function (){
    // must be in admin area
    if ( !is_admin() ){
        return false;
    }

    $required_dt_theme_version = '1.43.1';
    $wp_theme = wp_get_theme();
    $version = $wp_theme->version;
    /*
     * Check if the Disciple.Tools theme is loaded and is the latest required version
     */
    $is_theme_dt = class_exists( "Disciple_Tools" );
    if ( $is_theme_dt && version_compare( $version, $required_dt_theme_version, "<" ) ){
        add_action( 'admin_notices', function (){
            ?>
            <div class="notice notice-error notice-pii_obliterator is-dismissible" data-notice="pii_obliterator">
                Disciple
                Tools Theme not active or not latest version for PII Obliterator plugin.
            </div><?php
        } );
        return false;
    }
    if ( !$is_theme_dt ){
        return false;
    }
    /**
     * Load useful function from the theme
     */
    if ( !defined( 'DT_FUNCTIONS_READY' ) ){
        require_once get_template_directory() . '/dt-core/global-functions.php';
    }
    /*
     * Don't load the plugin on every rest request. Only those with the 'sample' namespace
     */
    $is_rest = dt_is_rest();
    if ( !$is_rest ){
        return PII_Obliterator::instance();
    }
    return false;
} );


/**
 * Class PII_Obliterator
 */
class PII_Obliterator{

    public $token = 'pii_obliterator';
    public $title = 'PII Obliterator';
    public $permissions = 'manage_options';

    /**  Singleton */
    private static $_instance = null;

    public static function instance(){
        if ( is_null( self::$_instance ) ){
            self::$_instance = new self();
        }
        return self::$_instance;
    }

    /**
     * Constructor function.
     * @access  public
     * @since   0.1.0
     */
    public function __construct(){

        if ( is_admin() ){
            add_action( "admin_menu", [ $this, "register_menu" ] );

            // Check for plugin updates
            if ( !class_exists( '\YahnisElsts\PluginUpdateChecker\v5\PucFactory' ) ){
                require( get_template_directory() . '/dt-core/libraries/plugin-update-checker/plugin-update-checker.php' );
            }
            $hosted_json = "https://raw.githubusercontent.com/DiscipleTools/disciple-tools-pii-obliterator/master/version-control.json";
            if ( class_exists( '\YahnisElsts\PluginUpdateChecker\v5\PucFactory' ) ){
                PucFactory::buildUpdateChecker(
                    $hosted_json,
                    __FILE__,
                    'disciple-tools-pii-obliterator'
                );
            }
        }


    } // End __construct()


    /**
     * Loads the subnav page
     * @since 0.1
     */
    public function register_menu(){
        add_submenu_page( 'dt_extensions', $this->title, $this->title, $this->permissions, $this->token, [ $this, 'content' ] );
    }

    /**
     * Menu stub. Replaced when Disciple.Tools Theme fully loads.
     */
    public function extensions_menu(){
    }

    /**
     * Builds page contents
     * @since 0.1
     */
    public function content(){

        if ( !current_user_can( $this->permissions ) ){ // manage_options limits this page to site administrators
            wp_die( 'You do not have sufficient permissions to access this page.' );
        }

        ?>
        <div class="wrap">
            <h2><?php echo esc_html( $this->title ) ?></h2>
            <div class="wrap">
                <div id="poststuff">
                    <div id="post-body" class="metabox-holder columns-2">
                        <div id="post-body-content">
                            <!-- Main Column -->

                            <?php $this->main_column(); ?>

                            <!-- End Main Column -->
                        </div><!-- end post-body-content -->
                        <div id="postbox-container-1" class="postbox-container">
                            <!-- Right Column -->

                            <?php $this->right_column(); ?>

                            <!-- End Right Column -->
                        </div><!-- postbox-container 1 -->
                        <div id="postbox-container-2" class="postbox-container">
                        </div><!-- postbox-container 2 -->
                    </div><!-- post-body meta box container -->
                </div><!--poststuff end -->
            </div><!-- wrap end -->
        </div><!-- End wrap -->

        <?php
    }

    public function main_column(){
        $confirm_text = $this->confirmation_text();
        $done = [];
        $blocked = $this->blocked_reason();
        if ( $blocked ){
            ?>
            <div class="notice notice-warning"><p><?php echo esc_html( $blocked ) ?></p></div>
            <?php
            return;
        }
        if ( isset( $_POST['pii_obliterator_nonce'] ) ){
            check_admin_referer( 'pii_obliterate', 'pii_obliterator_nonce' );
            $typed = isset( $_POST['pii_obliterator_confirm'] ) ? trim( sanitize_text_field( wp_unslash( $_POST['pii_obliterator_confirm'] ) ) ) : '';
            if ( $typed === $confirm_text ){
                $done = $this->obliterate();
            } else {
                ?>
                <div class="notice notice-error"><p>The confirmation text did not match. Nothing was changed.</p></div>
                <?php
            }
        }
        ?>
        <!-- Box -->
        <table class="widefat striped">
            <thead>
            <tr>
                <th><p style="max-width:450px">This process obliterates all personally identifiable information in this
                        system. It is completely irreversible. Ths action was designed to help developers
                        who are working on their local machines with security sensitive databases, so that they can
                        obliterate the pii sensitive info, but continue to develop
                        on the system. If this is not what you are doing, please consider stopping now. :)</p>
                    <form method="post">
                        <?php wp_nonce_field( 'pii_obliterate', 'pii_obliterator_nonce' ); ?>
                        <p>
                            <label for="pii_obliterator_confirm">Type <code><?php echo esc_html( $confirm_text ) ?></code> to confirm:</label><br>
                            <input type="text" id="pii_obliterator_confirm" name="pii_obliterator_confirm" autocomplete="off" style="width:100%;max-width:450px">
                        </p>
                        <p><button type="submit" class="button">Obliterate Away!</button></p>
                    </form>
                </th>
            </tr>
            </thead>
            <tbody>
            <?php foreach ( $done as $label ) : ?>
                <tr>
                    <td><?php echo esc_html( $label ) ?></td>
                </tr>
            <?php endforeach; ?>
            <?php if ( !empty( $done ) ) : ?>
                <tr>
                    <td>Finished!</td>
                </tr>
            <?php endif; ?>
            </tbody>
        </table>
        <br>
        <!-- End Box -->
        <?php
    }

    /**
     * Why the current user may not run the obliteration here, or an empty string if they may.
     */
    public function blocked_reason(){
        if ( !defined( 'WP_DEBUG' ) || !WP_DEBUG ){
            return 'The PII Obliterator only runs when WP_DEBUG is enabled in wp-config.php.';
        }
        if ( is_multisite() && !is_super_admin() ){
            return 'On a multisite network only a super admin can run the PII Obliterator.';
        }
        return '';
    }

    /**
     * This site's users, except the one running the obliteration, as rows of the given user fields.
     */
    private function site_users( $fields ){
        $users = get_users( [
            'blog_id' => get_current_blog_id(),
            'fields' => $fields,
            'exclude' => [ get_current_user_id() ],
        ] );
        return array_map( function ( $user ){
            return (array) $user;
        }, $users );
    }

    /**
     * The text an admin must type to confirm: this site's address without the scheme.
     */
    public function confirmation_text(){
        return untrailingslashit( preg_replace( '#^https?://#', '', home_url() ) );
    }

    /**
     * Runs every obliteration step and returns the labels of the steps that ran.
     */
    public function obliterate(){
        if ( $this->blocked_reason() ){
            return [];
        }
        if ( function_exists( 'set_time_limit' ) ){
            set_time_limit( 0 );
        }
        $post_types = array_values( array_diff( DT_Posts::get_post_types(), [ 'peoplegroups' ] ) );
        $done = [];
        $done[] = $this->obliterate_post_titles( $post_types );
        $done[] = $this->obliterate_post_fields( $post_types );
        $done[] = $this->obliterate_locations();
        $done[] = $this->obliterate_users();
        $done[] = $this->obliterate_secrets();
        $done[] = $this->obliterate_history();
        wp_cache_flush();
        return $done;
    }

    private function random_name(){
        $first = [ 'Alex', 'Amani', 'Ana', 'Ben', 'Chen', 'Dana', 'Eli', 'Fatima', 'Grace', 'Hana', 'Ivan', 'Jo', 'Kai', 'Lena', 'Malik', 'Nia', 'Omar', 'Priya', 'Rosa', 'Sam', 'Tomas', 'Yara', 'Zane' ];
        $last = [ 'Adams', 'Baker', 'Costa', 'Diallo', 'Evans', 'Fischer', 'Garcia', 'Haddad', 'Ito', 'Jensen', 'Kim', 'Lopez', 'Mensah', 'Novak', 'Okafor', 'Patel', 'Quinn', 'Rossi', 'Silva', 'Tanaka', 'Usman', 'Vargas', 'Wong' ];
        return [ $first[ random_int( 0, count( $first ) - 1 ) ], $last[ random_int( 0, count( $last ) - 1 ) ] ];
    }

    /* Record names, slugs and content */
    private function obliterate_post_titles( $post_types ){
        global $wpdb;
        $count = 0;
        foreach ( $post_types as $post_type ){
            $post_type_settings = DT_Posts::get_post_settings( $post_type, false );
            $label = $post_type_settings['label_singular'] ?? $post_type;
            $ids = $wpdb->get_col( $wpdb->prepare( "SELECT ID FROM $wpdb->posts WHERE post_type = %s", $post_type ) );
            foreach ( $ids as $id ){
                if ( $post_type === 'contacts' ){
                    $title = implode( ' ', $this->random_name() );
                } elseif ( $post_type === 'groups' ){
                    $title = $this->random_name()[1] . ' Group';
                } else {
                    $title = $label . ' ' . $id;
                }
                $wpdb->update( $wpdb->posts, [
                    'post_title' => $title,
                    'post_name' => $post_type . '-' . $id,
                    'post_content' => '',
                    'post_excerpt' => '',
                    'guid' => home_url( '/?p=' . $id ),
                ], [ 'ID' => $id ] );
                $count++;
            }
        }
        return sprintf( 'Record names, slugs and content replaced (%d records)', $count );
    }

    /* Contact methods, text fields and links on every record */
    private function obliterate_post_fields( $post_types ){
        global $wpdb;
        $count = 0;
        foreach ( $post_types as $post_type ){
            foreach ( DT_Posts::get_post_field_settings( $post_type, false ) as $field_key => $field ){
                $type = $field['type'] ?? '';
                $like = $wpdb->esc_like( $field_key ) . '\_%';
                if ( $type === 'communication_channel' ){
                    if ( strpos( $field_key, 'email' ) !== false ){
                        $count += (int) $wpdb->query( $wpdb->prepare( "UPDATE $wpdb->postmeta pm JOIN $wpdb->posts p ON p.ID = pm.post_id SET pm.meta_value = CONCAT( 'contact', pm.meta_id, '@example.invalid' ) WHERE p.post_type = %s AND pm.meta_key LIKE %s AND pm.meta_key NOT LIKE %s", $post_type, $like, '%\_details' ) );
                    } elseif ( strpos( $field_key, 'address' ) !== false ){
                        $count += (int) $wpdb->query( $wpdb->prepare( "UPDATE $wpdb->postmeta pm JOIN $wpdb->posts p ON p.ID = pm.post_id SET pm.meta_value = 'Fake Address, City, State, Zip' WHERE p.post_type = %s AND pm.meta_key LIKE %s AND pm.meta_key NOT LIKE %s", $post_type, $like, '%\_details' ) );
                    } elseif ( preg_match( '/phone|whatsapp|sms|signal|viber|telegram/', $field_key ) ){
                        $count += (int) $wpdb->query( $wpdb->prepare( "UPDATE $wpdb->postmeta pm JOIN $wpdb->posts p ON p.ID = pm.post_id SET pm.meta_value = CONCAT( '555-', LPAD( FLOOR( RAND() * 10000 ), 4, '0' ) ) WHERE p.post_type = %s AND pm.meta_key LIKE %s AND pm.meta_key NOT LIKE %s", $post_type, $like, '%\_details' ) );
                    } else {
                        $count += (int) $wpdb->query( $wpdb->prepare( "UPDATE $wpdb->postmeta pm JOIN $wpdb->posts p ON p.ID = pm.post_id SET pm.meta_value = CONCAT( 'scrubbed-', pm.meta_id ) WHERE p.post_type = %s AND pm.meta_key LIKE %s AND pm.meta_key NOT LIKE %s", $post_type, $like, '%\_details' ) );
                    }
                } elseif ( in_array( $type, [ 'text', 'textarea' ], true ) && !in_array( $field_key, [ 'name', 'title' ], true ) ){
                    $count += (int) $wpdb->query( $wpdb->prepare( "UPDATE $wpdb->postmeta pm JOIN $wpdb->posts p ON p.ID = pm.post_id SET pm.meta_value = 'Scrubbed text' WHERE p.post_type = %s AND pm.meta_key = %s AND pm.meta_value != ''", $post_type, $field_key ) );
                } elseif ( $type === 'link' ){
                    $count += (int) $wpdb->query( $wpdb->prepare( "UPDATE $wpdb->postmeta pm JOIN $wpdb->posts p ON p.ID = pm.post_id SET pm.meta_value = CONCAT( 'https://example.invalid/', pm.meta_id ) WHERE p.post_type = %s AND pm.meta_key LIKE %s", $post_type, $wpdb->esc_like( 'link_field_' . $field_key . '_' ) . '%' ) );
                }
            }
        }
        return sprintf( 'Contact methods, text fields and links replaced (%d values)', $count );
    }

    /* Exact locations are moved to the centre of their location grid area */
    private function obliterate_locations(){
        global $wpdb;
        $count = (int) $wpdb->query( "UPDATE $wpdb->dt_location_grid_meta lgm LEFT JOIN $wpdb->dt_location_grid lg ON lg.grid_id = lgm.grid_id SET lgm.lng = COALESCE( lg.longitude, 0 ), lgm.lat = COALESCE( lg.latitude, 0 ), lgm.label = COALESCE( lg.name, '' )" );
        $wpdb->query( "UPDATE $wpdb->dt_reports r LEFT JOIN $wpdb->dt_location_grid lg ON lg.grid_id = r.grid_id SET r.lng = lg.longitude, r.lat = lg.latitude, r.label = lg.name WHERE r.lng IS NOT NULL OR r.lat IS NOT NULL OR r.label IS NOT NULL" );
        return sprintf( 'Exact locations replaced with their area (%d locations)', $count );
    }

    /* This site's users, except the one running the obliteration */
    private function obliterate_users(){
        global $wpdb;
        $users = $this->site_users( [ 'ID' ] );
        $password_hash = wp_hash_password( wp_generate_password( 32, true, true ) );
        foreach ( $users as $user ){
            $id = (int) $user['ID'];
            [ $first, $last ] = $this->random_name();
            $wpdb->update( $wpdb->users, [
                'user_login' => 'dtuser' . $id,
                'user_nicename' => 'dtuser-' . $id,
                'display_name' => $first . ' ' . $last,
                'user_email' => 'dtuser' . $id . '@example.invalid',
                'user_url' => '',
                'user_pass' => $password_hash,
                'user_activation_key' => '',
            ], [ 'ID' => $id ] );
            update_user_meta( $id, 'first_name', $first );
            update_user_meta( $id, 'last_name', $last );
            update_user_meta( $id, 'nickname', $first . ' ' . $last );
            update_user_meta( $id, 'description', '' );
            $wpdb->query( $wpdb->prepare( "DELETE FROM $wpdb->usermeta WHERE user_id = %d AND ( meta_key = 'session_tokens' OR meta_key LIKE %s OR meta_key LIKE %s OR meta_key LIKE %s )", $id, 'dt\_user\_personal\_%', 'dt\_user\_work\_%', '%\_magic\_key' ) );
            $wpdb->query( $wpdb->prepare( "UPDATE $wpdb->postmeta a JOIN $wpdb->postmeta b ON b.post_id = a.post_id AND b.meta_key = 'corresponds_to_user' SET a.meta_value = %s WHERE a.meta_key = 'corresponds_to_user_name' AND b.meta_value = %d", 'dtuser' . $id, $id ) );
        }
        return sprintf( 'User logins, names, emails, passwords and profile fields replaced (%d users)', count( $users ) );
    }

    /* Magic link keys and site link tokens */
    private function obliterate_secrets(){
        global $wpdb;
        $keys = (int) $wpdb->query( $wpdb->prepare( "DELETE FROM $wpdb->postmeta WHERE meta_key LIKE %s", '%\_magic\_key' ) );
        $tokens = $wpdb->get_col( "SELECT pm.meta_id FROM $wpdb->postmeta pm JOIN $wpdb->posts p ON p.ID = pm.post_id WHERE p.post_type = 'site_link_system' AND pm.meta_key = 'token'" );
        foreach ( $tokens as $meta_id ){
            $wpdb->update( $wpdb->postmeta, [ 'meta_value' => bin2hex( random_bytes( 32 ) ) ], [ 'meta_id' => $meta_id ] );
        }
        return sprintf( 'Magic link keys deleted (%d) and site link tokens regenerated (%d)', $keys, count( $tokens ) );
    }

    /* Activity, comments, notifications and private field values */
    private function obliterate_history(){
        global $wpdb;
        $activity = (int) $wpdb->query( "DELETE FROM $wpdb->dt_activity_log" );
        $comments = (int) $wpdb->query( "DELETE FROM $wpdb->comments" );
        $wpdb->query( "DELETE FROM $wpdb->commentmeta" );
        $wpdb->query( "UPDATE $wpdb->posts SET comment_count = 0" );
        $wpdb->query( "DELETE FROM $wpdb->dt_notifications" );
        $wpdb->query( "DELETE FROM $wpdb->dt_notifications_queue" );
        $wpdb->query( "DELETE FROM $wpdb->dt_post_user_meta" );
        return sprintf( 'Activity log (%d rows), comments (%d), notifications and private field values deleted', $activity, $comments );
    }

    public function right_column(){
        ?>
        <!-- Box -->
        <table class="widefat striped">
            <thead>
            <tr>
                <th>WARNING!!</th>
            </tr>
            </thead>
            <tbody>
            <tr>
                <td>
                    This plugin has one purpose and once you click go it is done. This plugin is intended to
                    destructively wipe and replace all Personally Identifiable Information on this site: record names,
                    contact methods, text fields, exact locations, this site's users, activity, comments, magic link
                    keys and site link tokens. Settings and other plugins' data are not changed, so check a copy before
                    you share it.<br><br>
                    The primary use for this is for developers working on their local machine with copies of sites with
                    sensitive data.
                </td>
            </tr>
            </tbody>
        </table>
        <br>
        <!-- End Box -->
        <?php
    }

    /**
     * Method that runs only when the plugin is activated.
     *
     * @return void
     * @since  0.1
     * @access public
     */
    public static function activation(){

    }

    /**
     * Method that runs only when the plugin is deactivated.
     *
     * @return void
     * @since  0.1
     * @access public
     */
    public static function deactivation(){

    }

    /**
     * Magic method to output a string if trying to use the object as a string.
     *
     * @return string
     * @since  0.1
     * @access public
     */
    public function __toString(){
        return $this->token;
    }

    /**
     * Magic method to keep the object from being cloned.
     *
     * @return void
     * @since  0.1
     * @access public
     */
    public function __clone(){
        _doing_it_wrong( __FUNCTION__, esc_html( 'Whoah, partner!' ), '0.1' );
    }

    /**
     * Magic method to keep the object from being unserialized.
     *
     * @return void
     * @since  0.1
     * @access public
     */
    public function __wakeup(){
        _doing_it_wrong( __FUNCTION__, esc_html( 'Whoah, partner!' ), '0.1' );
    }

    /**
     * Magic method to prevent a fatal error when calling a method that doesn't exist.
     *
     * @param string $method
     * @param array $args
     *
     * @return null
     * @since  0.1
     * @access public
     */
    public function __call( $method = '', $args = array() ){
        // @codingStandardsIgnoreLine
        _doing_it_wrong( __FUNCTION__, esc_html( 'Whoah, partner!' ), '0.1' );
        unset( $method, $args );
        return null;
    }
}

// Register activation hook.
register_activation_hook( __FILE__, [ 'PII_Obliterator', 'activation' ] );
register_deactivation_hook( __FILE__, [ 'PII_Obliterator', 'deactivation' ] );