<?php

namespace CB\Plugin\Content\ContentbuilderngDownload\Extension;

/**
 * @version     6.0
 * @package     ContentBuilderNG Download
 * @copyright   Copyright © 2026 XDA+GIL 
 * @license     Released under the terms of the GNU General Public License
 **/

/** ensure this file is being included by a parent file */
\defined('_JEXEC') or die('Direct Access to this location is not allowed.');

use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\Filesystem\Folder;
use Joomla\Filesystem\File;
use Joomla\Filter\OutputFilter;
use Joomla\CMS\Uri\Uri;
use Joomla\CMS\Router\Route;
use Joomla\CMS\Plugin\PluginHelper;
use Joomla\CMS\Plugin\CMSPlugin;
use Joomla\Event\SubscriberInterface;
use CB\Component\Contentbuilderng\Administrator\Service\PermissionService;
use CB\Component\Contentbuilderng\Administrator\Helper\FormSourceFactory;
use CB\Component\Contentbuilderng\Administrator\Helper\DeliverableFileHelper;
use CB\Component\Contentbuilderng\Administrator\Helper\PackedDataHelper;
final class ContentbuilderngDownload extends CMSPlugin implements SubscriberInterface
{
    /**
     * Application object.
     *
     * @var    \Joomla\CMS\Application\CMSApplication
     * @since  5.0.0
     */
    protected $app;
    
    /**
     * Database object.
     *
     * @var    \Joomla\Database\DatabaseDriver
     * @since  5.0.0
     */
    protected $db;

    private function getResourceHits(string $type, string $resourceId, int $elementId): ?int
    {
        $query = $this->db->getQuery(true)
            ->select($this->db->quoteName('hits'))
            ->from($this->db->quoteName('#__contentbuilderng_resource_access'))
            ->where($this->db->quoteName('type') . ' = ' . $this->db->quote($type))
            ->where($this->db->quoteName('resource_id') . ' = ' . $this->db->quote($resourceId))
            ->where($this->db->quoteName('element_id') . ' = ' . $elementId);
        $this->db->setQuery($query);
        $hits = $this->db->loadResult();

        return $hits === null ? null : (int) $hits;
    }

    private function incrementResourceHits(
        string $type,
        int $formId,
        int $elementId,
        string $resourceId
    ): void {
        if ($this->getResourceHits($type, $resourceId, $elementId) === null) {
            $query = $this->db->getQuery(true)
                ->insert($this->db->quoteName('#__contentbuilderng_resource_access'))
                ->columns($this->db->quoteName(['type', 'form_id', 'element_id', 'resource_id', 'hits']))
                ->values(implode(', ', [
                    $this->db->quote($type),
                    (string) $formId,
                    (string) $elementId,
                    $this->db->quote($resourceId),
                    '1',
                ]));
        } else {
            $query = $this->db->getQuery(true)
                ->update($this->db->quoteName('#__contentbuilderng_resource_access'))
                ->set($this->db->quoteName('form_id') . ' = ' . $formId)
                ->set($this->db->quoteName('hits') . ' = ' . $this->db->quoteName('hits') . ' + 1')
                ->where($this->db->quoteName('type') . ' = ' . $this->db->quote($type))
                ->where($this->db->quoteName('resource_id') . ' = ' . $this->db->quote($resourceId))
                ->where($this->db->quoteName('element_id') . ' = ' . $elementId);
        }

        $this->db->setQuery($query);
        $this->db->execute();
    }

    /**
     * Upload directory of a field: its own setting, else the view's, with
     * {CBSite} resolved and any token part ({userid}...) cut off.
     */
    private function resolveUploadBase(int $elementId, string $formUploadDirectory): string
    {
        $query = $this->db->getQuery(true)
            ->select($this->db->quoteName('options'))
            ->from($this->db->quoteName('#__contentbuilderng_elements'))
            ->where($this->db->quoteName('id') . ' = :id')
            ->bind(':id', $elementId, \Joomla\Database\ParameterType::INTEGER);
        $this->db->setQuery($query);

        $options = PackedDataHelper::decodePackedData((string) $this->db->loadResult(), null, false);
        $directory = \is_object($options) && \is_string($options->upload_directory ?? null) ? trim($options->upload_directory) : '';

        if ($directory === '') {
            $directory = trim($formUploadDirectory);
        }

        $directory = str_replace('\\', '/', str_replace(['{CBSite}', '{cbsite}'], JPATH_SITE, $directory));
        $token = strpos($directory, '{');

        if ($token !== false) {
            $directory = substr($directory, 0, $token);
        }

        $directory = rtrim($directory, '/');

        if ($directory === '') {
            return '';
        }

        return $directory[0] === '/' || preg_match('#^[A-Za-z]:/#', $directory) === 1
            ? $directory
            : rtrim(str_replace('\\', '/', JPATH_SITE), '/') . '/' . $directory;
    }

    /**
     * A downloaded file must lie in the upload directory configured for its
     * field. Without a configured directory only the file-type and site-root
     * checks apply, as before.
     */
    private function isInsideUploadDirectory(string $file, int $elementId, string $formUploadDirectory): bool
    {
        $base = $this->resolveUploadBase($elementId, $formUploadDirectory);

        if ($base === '') {
            return true;
        }

        $realBase = realpath($base);
        $realFile = realpath($file);

        if ($realBase === false || $realFile === false) {
            return false;
        }

        return str_starts_with(
            str_replace('\\', '/', $realFile),
            rtrim(str_replace('\\', '/', $realBase), '/') . '/'
        );
    }

    /** @return array<string, string> */
    #[\Override]
    public static function getSubscribedEvents(): array
    {
        return ['onContentPrepare' => 'onContentPrepare'];
    }

    /**
     * @param string $filename
     * @return string|false
     */
    function mime_content_type($filename)
    {

        $mime_types = array(

            'txt' => 'text/plain',
            'htm' => 'text/html',
            'html' => 'text/html',
            'php' => 'text/html',
            'css' => 'text/css',
            'js' => 'application/javascript',
            'json' => 'application/json',
            'xml' => 'application/xml',
            'swf' => 'application/x-shockwave-flash',
            'flv' => 'video/x-flv',

            // images
            'png' => 'image/png',
            'jpe' => 'image/jpeg',
            'jpeg' => 'image/jpeg',
            'jpg' => 'image/jpeg',
            'gif' => 'image/gif',
            'bmp' => 'image/bmp',
            'ico' => 'image/vnd.microsoft.icon',
            'tiff' => 'image/tiff',
            'tif' => 'image/tiff',
            'svg' => 'image/svg+xml',
            'svgz' => 'image/svg+xml',

            // archives
            'zip' => 'application/zip',
            'rar' => 'application/x-rar-compressed',
            'exe' => 'application/x-msdownload',
            'msi' => 'application/x-msdownload',
            'cab' => 'application/vnd.ms-cab-compressed',

            // audio/video
            'mp3' => 'audio/mpeg',
            'qt' => 'video/quicktime',
            'mov' => 'video/quicktime',

            // adobe
            'pdf' => 'application/pdf',
            'psd' => 'image/vnd.adobe.photoshop',
            'ai' => 'application/postscript',
            'eps' => 'application/postscript',
            'ps' => 'application/postscript',

            // ms office
            'doc' => 'application/msword',
            'rtf' => 'application/rtf',
            'xls' => 'application/vnd.ms-excel',
            'ppt' => 'application/vnd.ms-powerpoint',

            // open office
            'odt' => 'application/vnd.oasis.opendocument.text',
            'ods' => 'application/vnd.oasis.opendocument.spreadsheet',
        );

        $ext = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
        if (array_key_exists($ext, $mime_types)) {
            return $mime_types[$ext];
        } elseif (function_exists('finfo_open')) {
            $finfo = finfo_open(FILEINFO_MIME);
            $mimetype = $finfo !== false ? finfo_file($finfo, $filename) : false;
            // finfo_close($finfo);
            return $mimetype;
        } else {
            return 'application/octet-stream';
        }
    }

	/**
	 * @param \stdClass|null $article
	 * @param mixed $context
	 * @param \stdClass|null $form
	 * @param mixed $is_list
	 * @param \stdClass|null $item
	 * @param mixed $limitstart
	 * @param mixed $params
	 * @return bool
	 */
	function onContentPrepare($context = '', $article = null, $params = null, $limitstart = 0, $is_list = false, $form = null, $item = null)
    {

         if ($context instanceof \Joomla\Event\EventInterface) {
            $event = $context;
            $eventContext = $event->getArgument('context');
            $context = is_string($eventContext) ? $eventContext : '';
            /** @var \stdClass|null $article Joomla passes a table or a plain object, both used as property bags. */
            $article = $event->getArgument('subject') ?? $event->getArgument('article') ?? $event->getArgument('item');
            $params = $event->getArgument('params') ?? $params;
            $page = ($event->getArgument('page') ?? $event->getArgument('limitstart') ?? $limitstart);
            $limitstart = is_numeric($page) ? (int) $page : 0;
        }

        $protect = false;

        /** @var \stdClass $plugin */
        $plugin = PluginHelper::getPlugin('content', 'contentbuilderng_download');
    //    $params = new Registry;
    //    $pluginParams = $params->loadString($plugin->params);


        $lang = $this->app->getLanguage();
        $lang->load('plg_content_contentbuilderng_download', JPATH_ADMINISTRATOR);

        /*
         * As of Joomla! 1.6 there is just the text passed if the article data is not passed in article context.
         * (for instance with categories).
         * But we need the article id, so we use the article id flag from content generation.
         */
        if (is_object($article) && !isset($article->id) && !isset($article->cbrecord) && isset($article->text) && $article->text) {
            preg_match_all("/<!--\(cbArticleId:(\d{1,})\)-->/si", $article->text, $matched_id);
            if (isset($matched_id[1][0])) {
                $article->id = intval($matched_id[1][0]);
            }
        }

        // if this content plugin has been called from within list context
        $listFieldName = '';
        if ($is_list) {

            if (!$article || !$form || !$item || !trim($article->text)) {
                return true;
            }

            $article->cbrecord = $form;
            $article->cbrecord->items = array();
            $article->cbrecord->items[0] = $item;
            $article->cbrecord->record_id = $item->colRecord;
            $listFieldName = $item->recName;

        }

        if (!is_dir(JPATH_SITE .'/media/contentbuilderng')) {
            Folder::create(JPATH_SITE .'/media/contentbuilderng');
        }

        if (!file_exists(JPATH_SITE .'/media/contentbuilderng/index.html'))
            File::write(JPATH_SITE .'/media/contentbuilderng/index.html', $def = '');

        if (!is_dir(JPATH_SITE .'/media/contentbuilderng/plugins')) {
            Folder::create(JPATH_SITE .'/media/contentbuilderng/plugins');
        }

        if (!file_exists(JPATH_SITE .'/media/contentbuilderng/plugins/index.html'))
            File::write(JPATH_SITE .'/media/contentbuilderng/plugins/index.html', $def = '');

        if (!is_dir(JPATH_SITE .'/media/contentbuilderng/plugins/download')) {
            Folder::create(JPATH_SITE .'/media/contentbuilderng/plugins/download');
        }

        if (!file_exists(JPATH_SITE .'/media/contentbuilderng/plugins/download/index.html'))
            File::write(JPATH_SITE .'/media/contentbuilderng/plugins/download/index.html', $def = '');

        if (isset($article->id) || isset($article->cbrecord)) {

            $matches = array();

            preg_match_all("/\{CBDownload([^}]*)\}/i", $article->text, $matches);

            if ($matches[0] !== []) {

                $record = null;
                $formUploadDirectory = '';
                $default_title = '';
                $protect = 0;
                $form_id = 0;
                $record_id = 0;
                $type = '';

                $frontend = true;
                if ($this->app->isClient('administrator')) {
                    $frontend = false;
                }

                if (isset($article->id) && $article->id && !isset($article->cbrecord)) {

                    // try to obtain the record id if if this is just an article
                    $query = $this->db->getQuery(true)
                        ->select([
                            $this->db->quoteName('form.title_field'),
                            $this->db->quoteName('form.protect_upload_directory'),
                            $this->db->quoteName('form.upload_directory'),
                            $this->db->quoteName('form.reference_id'),
                            $this->db->quoteName('article.record_id'),
                            $this->db->quoteName('article.form_id'),
                            $this->db->quoteName('form.type'),
                            $this->db->quoteName('form.published_only'),
                            $this->db->quoteName('form.own_only'),
                            $this->db->quoteName('form.own_only_fe'),
                        ])
                        ->from($this->db->quoteName('#__contentbuilderng_articles', 'article'))
                        ->innerJoin(
                            $this->db->quoteName('#__contentbuilderng_forms', 'form')
                            . ' ON ' . $this->db->quoteName('form.id') . ' = ' . $this->db->quoteName('article.form_id')
                        )
                        ->where($this->db->quoteName('form.published') . ' = 1')
                        ->where($this->db->quoteName('article.article_id') . ' = ' . (int) $article->id);
                    $this->db->setQuery($query);
                    $data = $this->db->loadAssoc();
                    if (!is_array($data) || empty($data['type']) || !array_key_exists('reference_id', $data)) {
                        return true;
                    }

                    $form = FormSourceFactory::getForm((string) $data['type'], (string) $data['reference_id']);
                    if (!$form || !$form->exists) {
                        return true;
                    }

                    $protect = $data['protect_upload_directory'];
                    $formUploadDirectory = (string) ($data['upload_directory'] ?? '');
                    $record = $form->getRecord($data['record_id'], $data['published_only'], $frontend ? ($data['own_only_fe'] ? (int) ($this->app->getIdentity()->id ?? 0) : -1) : ($data['own_only'] ? (int) ($this->app->getIdentity()->id ?? 0) : -1), true);
                    $default_title = $data['title_field'];
                    $form_id = $data['form_id'];
                    $record_id = $data['record_id'];
                    $type = $data['type'];

                } else if (isset($article->cbrecord) && isset($article->cbrecord->id) && $article->cbrecord->id) {
                    /** @var \stdClass $cbRecord */
                    $cbRecord = $article->cbrecord;
                    $protect = $cbRecord->protect_upload_directory;
                    $formUploadDirectory = \is_string($cbRecord->upload_directory ?? null) ? $cbRecord->upload_directory : '';
                    $record = $cbRecord->items;
                    $default_title = $cbRecord->title_field;
                    $form_id = $cbRecord->id;
                    $record_id = $cbRecord->record_id;
                    $type = $cbRecord->type;

                }

                // A list row is already filtered by the list view, but a download request on it
                // must still pass the view permission check: its token is not a secret.
                if (!$is_list || $this->app->getInput()->get->getString('contentbuilderng_download_file', '') !== '') {

                    (PermissionService::createFromRuntimeContext())->setPermissions($form_id, $record_id, $frontend ? '_fe' : '');

                    if ($frontend) {
                        if (!(PermissionService::createFromRuntimeContext())->authorizeFe('view')) {
                            if ($this->app->getInput()->get->getString('contentbuilderng_download_file', '')) {
                                ob_end_clean();
                                die('No Access');
                            } else {
                                return true;
                            }
                        }
                    } else {
                        if (!(PermissionService::createFromRuntimeContext())->authorize('view')) {
                            if ($this->app->getInput()->get->getString('contentbuilderng_download_file', '')) {
                                ob_end_clean();
                                die('No Access');
                            } else {
                                return true;
                            }
                        }
                    }
                }

                if (!trim($default_title)) {
                    $default_title = strtotime('now');
                }

                $i = 0;
                foreach ($matches[1] as $match) {

                    $out = '';
                    $field = $is_list ? $listFieldName : '';
                    $box_style = 'border-width:thin::border-color:#000000::border-style:dashed::padding:5px::';
                    $info_style = '';
                    $align = '';
                    $info = true;
                    $hide_filename = false;
                    $hide_mime = false;
                    $hide_size = false;
                    $hide_downloads = false;

                    $options = explode(';', trim($match));
                    foreach ($options as $option) {
                        $keyval = explode(':', trim($option), 2);
                        if (count($keyval) == 2) {

                            $value = trim($keyval[1]);
                            switch (strtolower(trim($keyval[0]))) {
                                case 'field':
                                    $field = $value;
                                    break;
                                case 'info-style':
                                    $info_style = $value;
                                    break;
                                case 'box-style':
                                    $box_style = $value;
                                    break;
                                case 'align':
                                    $align = $value;
                                    break;
                                case 'info':
                                    $info = $value == 'true' ? true : false;
                                    break;
                                case 'hide-filename':
                                    $hide_filename = $value == 'true' ? true : false;
                                    break;
                                case 'hide-mime':
                                    $hide_mime = $value == 'true' ? true : false;
                                    break;
                                case 'hide-size':
                                    $hide_size = $value == 'true' ? true : false;
                                    break;
                                case 'hide-downloads':
                                    $hide_downloads = $value == 'true' ? true : false;
                                    break;
                            }
                        }
                    }

                    $is_series = false;

                    if ($field && is_array($record)) {

                        /** @var \stdClass $item */
                        foreach ($record as $item) {
                            if ($default_title == $item->recElementId) {
                                $default_title = $item->recValue;
                                break;
                            }
                        }

                        /** @var \stdClass $item */
                        foreach ($record as $item) {

                            if ($item->recName == $field) {

                                $the_files = explode("\n", str_replace("\r", '', $item->recValue));

                                $the_files_size = count($the_files);

                                if ($the_files_size > 0) {
                                    $is_series = true;
                                }

                                for ($fcnt = 0; $fcnt < $the_files_size; $fcnt++) {

                                    $the_value = str_replace(array('{CBSite}', '{cbsite}'), JPATH_SITE, trim($the_files[$fcnt]));

                                    if ($the_value) {

                                        // The path comes from stored record data. Never touch (probe,
                                        // stat or serve) anything outside the site root: without this
                                        // containment check a crafted field value turns this plugin
                                        // into an arbitrary file read primitive.
                                        $exists = DeliverableFileHelper::isDeliverable($the_value)
                                            && $this->isInsideUploadDirectory($the_value, (int) $item->recElementId, $formUploadDirectory);

                                        if ($exists) {

                                            if (function_exists('finfo_open')) {
                                                $finfo = finfo_open(FILEINFO_MIME_TYPE);
                                                $mime = $finfo !== false ? finfo_file($finfo, $the_value) : false;
                                                // finfo_close($finfo);
                                            } else {
                                                $mime = $this->mime_content_type($the_value);
                                            }

                                            if ($this->app->getInput()->get->getString('contentbuilderng_download_file', '') == sha1($field . $the_value)) {

                                                $download_name = basename(OutputFilter::stringURLSafe($default_title) . '_' . $the_value);
                                                $file_id = md5($type . $item->recElementId . $the_value);

                                                if (!$this->app->getSession()->get('com_contentbuilderng.plugin.download.downloaded' . $type . $item->recElementId . $file_id, false)) {

                                                    $this->incrementResourceHits(
                                                        (string) $type,
                                                        (int) $form_id,
                                                        (int) $item->recElementId,
                                                        $file_id
                                                    );
                                                }

                                                $this->app->getSession()->set('com_contentbuilderng.plugin.download.downloaded' . $type . $item->recElementId . $file_id, true);

                                                // clean up before displaying
                                                @ob_end_clean();

                                                // Strip anything that could break out of the quoted
                                                // header value, and always offer the file as an
                                                // attachment so it is never rendered inline.
                                                $safeName = str_replace(['"', '\\', "\r", "\n"], '', $download_name);

                                                $this->app->setHeader('Content-Type', 'application/octet-stream', true);
                                                $this->app->setHeader('X-Content-Type-Options', 'nosniff', true);
                                                $this->app->setHeader(
                                                    'Content-Disposition',
                                                    'attachment; filename="' . $safeName . '"; filename*=UTF-8\'\'' . rawurlencode($download_name),
                                                    true
                                                );
                                                $this->app->setHeader('Content-Length', (string) filesize($the_value), true);
                                                $this->app->sendHeaders();

                                                // NOTE: if running IIS and CGI, raise the CGI timeout to serve large files
                                                $this->readfile_chunked($the_value);

                                                $this->app->close();
                                            }

                                            $info_style_ = $info_style;
                                            $box_style_ = $box_style;
                                            $info_ = $info;
                                            $align_ = $align;

                                            $download_name = basename(OutputFilter::stringURLSafe($default_title) . '_' . $the_value);
                                            $file_id = md5($type . $item->recElementId . $the_value);

                                            $hits = $this->getResourceHits(
                                                (string) $type,
                                                $file_id,
                                                (int) $item->recElementId
                                            );

                                            if (!$hits) {
                                                $hits = 0;
                                            }

                                            $size = @number_format(filesize($the_value) / (1024 * 1024), 2) . ' MB';
                                            if (!floatval($size)) {
                                                $size = @number_format(filesize($the_value) / (1024), 2) . ' kb';
                                            }

                                            $hide_filename_ = $hide_filename;
                                            $hide_mime_ = $hide_mime;
                                            $hide_size_ = $hide_size;
                                            $hide_downloads_ = $hide_downloads;

                                            $url = Uri::getInstance()->toString();
                                            //fixing downloads on other pages than page 1
                                            if (Factory::getApplication()->getInput()->get('controller', '', 'string') == 'list') {
                                                $url = Uri::getInstance()->base() . 'index.php?option=com_contentbuilderng&amp;task=list.display&amp;id=' . intval($form_id) . '&amp;limitstart=' . Factory::getApplication()->getInput()->getInt('limitstart', 0);
                                            }

                                            $open_ = Route::_($url . (strstr($url, '?') !== false ? '&' : '?') . 'contentbuilderng_download_file=' . sha1($field . $the_value));

                                            $out .= '<div style="' . ($align_ ? 'float: ' . $align_ . ';' : '') . str_replace('::', ';', $box_style_) . '">
                                                        <a href="' . $open_ . '">' . Text::_('COM_CONTENTBUILDERNG_PLUGIN_DOWNLOAD_DOWNLOAD') . '</a>'
                                                . ($info_ ?
                                                    '<div style="' . (str_replace('::', ';', $info_style_)) . '">
                                                                    ' . ($hide_filename_ ? '' : '<span class="cbPluginDownloadFilename">' . Text::_('COM_CONTENTBUILDERNG_PLUGIN_DOWNLOAD_FILENAME') . ':</span> ' . $download_name . '<br/>') . '
                                                                    ' . ($hide_mime_ ? '' : '<span class="cbPluginDownloadMime">' . Text::_('COM_CONTENTBUILDERNG_PLUGIN_DOWNLOAD_MIME') . ':</span> ' . $mime . '<br/>') . '
                                                                    ' . ($hide_size_ ? '' : '<span class="cbPluginDownloadSize">' . Text::_('COM_CONTENTBUILDERNG_PLUGIN_DOWNLOAD_SIZE') . ':</span> ' . $size . '<br/>') . '
                                                                    ' . ($hide_downloads_ ? '' : '<span class="cbPluginDownloadDownloads">' . Text::_('COM_CONTENTBUILDERNG_PLUGIN_DOWNLOAD_DOWNLOADS') . ':</span> ' . $hits . '<br/>') . '
                                                                 </div>' : '') . '</div>';

                                            if ($is_series && $align_ && (strtolower($align_) == 'left' || strtolower($align_) == 'right')) {
                                                $out .= '<div style="float:' . strtolower($align_) . ';width: 5px;">&nbsp;</div>';
                                            }
                                        }
                                    }
                                }
                            }
                        }
                    }

                    if ($is_series && $align && (strtolower($align) == 'left' || strtolower($align) == 'right')) {
                        $out .= '<div style="clear:' . strtolower($align) . ';"></div>';
                    }

                    $article->text = str_replace($matches[0][$i], $out, $article->text);

                    $i++;
                }
            }
        }

        return true;
    }

    /**
     * @param string $filename
     * @return bool
     */
    function readfile_chunked($filename)
    {
        $chunksize = 1 * (1024 * 1024); // how many bytes per chunk
        $buffer = '';
        $handle = @fopen($filename, 'rb');
        if ($handle === false) {
            return false;
        }
        while (!@feof($handle)) {
            $buffer = @fread($handle, $chunksize);
            print $buffer;
        }
        return @fclose($handle);
    }
}
