<?php

/**
 * ContentBuilder NG Form table.
 *
 * Table description.
 *
 * @package     ContentBuilderNG
 * @subpackage  Administrator.Tables
 * @author      Markus Bopp
 * @author      XDA+GIL
 * @copyright   Copyright © 2024–2026 XDA+GIL
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 * @link        https://breezingforms-ng.vcmb.fr
 * @since       6.0.0  Joomla 6 rewrite.
 *
 * SPDX-License-Identifier: GPL-2.0-or-later
 */

namespace CB\Component\Contentbuilderng\Administrator\Table;

// No direct access
\defined('_JEXEC') or die('Restricted access');
use Joomla\CMS\Table\Table;
use Joomla\Database\DatabaseDriver;

class FormTable extends Table
{
    /**
     * Primary Key
     *
     * @var int
     */
    public $id = 0;

    /** @var mixed */
    public $type = '';
    /** @var mixed */
    public $reference_id = 0;
    /** @var mixed */
    public $name = '';
    /** @var mixed */
    public $title = '';
    /** @var mixed */
    public $tag = '';

    /** @var int|string Joomla category (com_contentbuilderng) the view is filed under. */
    public $catid = 0;
    /** @var mixed */
    public $created = null;
    /** @var mixed */
    public $modified = null;
    /** @var mixed */
    public $created_by = 0;
    /** @var mixed */
    public $details_template = '';
    /** @var mixed */
    public $details_prepare = '';
    /** @var mixed */
    public $editable_template = '';
    /** @var mixed */
    public $editable_prepare = '';

    /** @var mixed */
    public $email_template = '';
    /** @var mixed */
    public $email_subject = '';
    /** @var mixed */
    public $email_alternative_from = '';
    /** @var mixed */
    public $email_alternative_fromname = '';
    /** @var mixed */
    public $email_recipients = '';
    /** @var mixed */
    public $email_recipients_attach_uploads = '';
    /** @var mixed */
    public $email_html = '';

    /** @var mixed */
    public $email_admin_template = '';
    /** @var mixed */
    public $email_admin_subject = '';
    /** @var mixed */
    public $email_admin_alternative_from = '';
    /** @var mixed */
    public $email_admin_alternative_fromname = '';
    /** @var mixed */
    public $email_admin_recipients = '';
    /** @var mixed */
    public $email_admin_recipients_attach_uploads = '';
    /** @var mixed */
    public $email_admin_html = '';

    /** @var mixed */
    public $modified_by = 0;
    /** @var mixed */
    public $print_button = 1;
    /** @var mixed */
    public $metadata = 1;
    /** @var mixed */
    public $export_xls = 0;
    /** @var mixed */
    public $edit_button = 0;
    /** @var mixed */
    public $new_button = 0;
    /** @var mixed */
    public $list_state = 0;
    /** @var mixed */
    public $list_publish = 0;
    /** @var mixed */
    public $list_rating = 0;
    /** @var mixed */
    public $select_column = 0;
    /** @var mixed */
    public $show_id_column = 0;
    /** @var mixed */
    public $export_id_column = 1;
    /** @var mixed */
    public $export_state_column = 0;
    /** @var mixed */
    public $export_publish_column = 0;
    /** @var mixed */
    public $use_view_name_as_title = 0;
    /** @var mixed */
    public $intro_text = '';
    /** @var mixed */
    public $published_only = 0;
    /** @var mixed */
    public $display_in = 0;
    /** @var mixed */
    public $ordering = 0;
    /** @var mixed */
    public $own_only = 0;
    /** @var mixed */
    public $own_only_fe = 0;
    /** @var mixed */
    public $published = 0;
    /** @var mixed */
    public $config = '';
    /** @var mixed */
    public $initial_sort_order = -1;
    /** @var mixed */
    public $initial_sort_order2 = -1;
    /** @var mixed */
    public $initial_sort_order3 = -1;
    /** @var mixed */
    public $initial_order_dir = 'desc';
    /** @var mixed */
    public $initial_order_dir2 = 'asc';
    /** @var mixed */
    public $initial_order_dir3 = 'asc';
    /** @var mixed */
    public $create_articles = 0;
    /** @var mixed */
    public $default_section = 0;
    /** @var mixed */
    public $default_category = 0;
    /** @var mixed */
    public $title_field = 0;
    /** @var mixed */
    public $delete_articles = 1;
    /** @var mixed */
    public $edit_by_type = 0;
    /** @var mixed */
    public $email_notifications = 1;
    /** @var mixed */
    public $email_update_notifications = 0;
    /** @var mixed */
    public $limited_article_options = 1;
    /** @var mixed */
    public $limited_article_options_fe = 1;
    /** @var mixed */
    public $upload_directory = 'media/com_contentbuilderng/upload';
    /** @var mixed */
    public $protect_upload_directory = 1;
    /** @var mixed */
    public $last_update = null;
    /** @var mixed */
    public $limit_add = 0;
    /** @var mixed */
    public $limit_edit = 0;
    /** @var mixed */
    public $verification_required_view = 0;
    /** @var mixed */
    public $verification_days_view = 0;
    /** @var mixed */
    public $verification_required_new = 0;
    /** @var mixed */
    public $verification_days_new = 0;
    /** @var mixed */
    public $verification_required_edit = 0;
    /** @var mixed */
    public $verification_days_edit = 0;
    /** @var mixed */
    public $verification_url_view = '';
    /** @var mixed */
    public $verification_url_new = '';
    /** @var mixed */
    public $verification_url_edit = '';
    /** @var mixed */
    public $default_lang_code = '*';
    /** @var mixed */
    public $default_lang_code_ignore = 0;
    /** @var mixed */
    public $show_all_languages_fe = 1;
    /** @var mixed */
    public $list_language = 0;
    /** @var mixed */
    public $default_publish_up_days = 0;
    /** @var mixed */
    public $default_publish_down_days = 0;
    /** @var mixed */
    public $default_access = 0;
    /** @var mixed */
    public $default_featured = 0;
    /** @var mixed */
    public $list_article = 0;
    /** @var mixed */
    public $list_author = 0;
    /** @var mixed */
    public $list_last_modification = 0;
    /** @var mixed */
    public $cb_show_author = 1;
    /** @var mixed */
    public $cb_show_top_bar = 1;
    /** @var mixed */
    public $cb_show_bottom_bar = 0;
    /** @var mixed */
    public $cb_show_details_top_bar = 1;
    /** @var mixed */
    public $cb_show_details_bottom_bar = 0;
    /** @var mixed */
    public $show_back_button = 1;
    /** @var mixed */
    public $show_title_breadcrumb = 1;
    /** @var mixed */
    public $cb_filter_in_title = 0;
    /** @var mixed */
    public $cb_prefix_in_title = 0;
    /** @var mixed */
    public $debug_mode = 0;
    /** @var mixed */
    public $debug_show_bf_id = 0;
    /** @var mixed */
    public $debug_enable_logs = 0;
    /** @var mixed */
    public $debug_show_request_logs = 0;
    /** @var mixed */
    public $debug_show_permissions = 0;
    /** @var mixed */
    public $debug_show_filters = 0;
    /** @var mixed */
    public $debug_show_cb_id = 0;

    /** @var mixed */
    public $act_as_registration = 0;
    /** @var mixed */
    public $registration_username_field = '';
    /** @var mixed */
    public $registration_password_field = '';
    /** @var mixed */
    public $registration_password_repeat_field = '';
    /** @var mixed */
    public $registration_email_field = '';
    /** @var mixed */
    public $registration_email_repeat_field = '';
    /** @var mixed */
    public $registration_name_field = '';

    /** @var mixed */
    public $auto_publish = 0;

    /** @var mixed */
    public $force_login = 0;
    /** @var mixed */
    public $force_url = '';

    /** @var mixed */
    public $registration_bypass_plugin = '';
    /** @var mixed */
    public $registration_bypass_plugin_params = '';
    /** @var mixed */
    public $registration_bypass_verification_name = '';
    /** @var mixed */
    public $registration_bypass_verify_view = '';

    /** @var mixed */
    public $theme_plugin = '';

    /** @var mixed */
    public $rating_slots = 5;

    /** @var mixed */
    public $rand_date_update = null;
    /** @var mixed */
    public $rand_update = '86400';

    /** @var mixed */
    public $article_record_impact_publish = 0;
    /** @var mixed */
    public $article_record_impact_language = 0;

    /** @var mixed */
    public $allow_external_filter = 0;

    /** @var mixed */
    public $show_filter = 1;

    /** @var mixed */
    public $show_state_filter = 0;

    /** @var mixed */
    public $show_records_per_page = 1;

    /** @var mixed */
    public $button_bar_sticky = 0;

    /** @var mixed */
    public $list_header_sticky = 0;

    /** @var mixed */
    public $show_preview_link = 0;

    /** @var mixed */
    public $initial_list_limit = -1;

    /** @var mixed */
    public $maximum_records = 0;

    /** @var mixed */
    public $save_button_title = '';

    /** @var mixed */
    public $apply_button_title = '';

    /** @var mixed */
    public $filter_exact_match = 1;

    /**
     * Constructor
     *
     * @param DatabaseDriver $db Database connector object
     */
    public function __construct(DatabaseDriver $db)
    {
        parent::__construct('#__contentbuilderng_forms', 'id', $db);

        // Joomla attend un champ "state" pour publish/unpublish au lieu de "published"
        $this->setColumnAlias('state', 'published');
    }
}
