<?php

/**
 * @version     6.0
 * @package     ContentBuilderNG No Verify
 * @copyright   Copyright © 2026 XDA+GIL
 * @license     Released under the terms of the GNU General Public License
 **/

namespace CB\Plugin\Content\ContentbuilderngVerify\Extension;

/** ensure this file is being included by a parent file */

\defined('_JEXEC') or die('Direct Access to this location is not allowed.');

use Joomla\CMS\Uri\Uri;
use Joomla\CMS\Factory;
use Joomla\CMS\Plugin\CMSPlugin;
use Joomla\Event\SubscriberInterface;
use Joomla\CMS\Plugin\PluginHelper;

final class ContentbuilderngVerify extends CMSPlugin implements SubscriberInterface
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


    /** @return array<string, string> */
    #[\Override]
    public static function getSubscribedEvents(): array
    {
        return ['onContentPrepare' => 'onContentPrepare'];
    }

    /**
     * @param string $value
     * @return string
     */
    public function getValueByLanguage($value)
    {

        $firstval = '';
        $parts = explode('|', $value);

        foreach ($parts as $part) {
            $keyval = explode('___', $part, 2);
            if (count($keyval) == 2) {
                if (!$firstval) {
                    $firstval = trim($keyval[1]);
                }
                $lang = strtolower(trim($keyval[0]));
                $val = trim($keyval[1]);
                if ($lang && $lang == strtolower(Factory::getApplication()->getInput()->getString('lang', ''))) {
                    return $val;
                }
            }
        }

        if ($firstval) {
            return $firstval;
        }

        return $value;
    }

    /**
     * @param \stdClass|null $article
     * @param mixed $context
     * @param mixed $limitstart
     * @param mixed $params
     * @return bool
     */
    public function onContentPrepare($context = '', $article = null, $params = null, $limitstart = 0)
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

        if (!$article || !isset($article->text)) {
            return true;
        }

        $matches = array();
        preg_match_all("/\{CBVerify([^}]*)\}/i", $article->text, $matches);

        if ($matches[0] !== []) {
            $i = 0;
            foreach ($matches[1] as $match) {
                $return_admin = '';
                $return_site = '';
                $plugin = '';
                $verification_name = '';
                $verification_msg = '';
                $image = 'none';
                $image_width = '';
                $image_height = '';
                $desc = 'Verify';
                $verify_view = '';
                $verify_levels = '';
                $require_view = '0';
                $plugin_options = array();

                $options = explode(';', trim($match));
                foreach ($options as $option) {
                    $keyval = explode(':', trim($option), 2);
                    if (count($keyval) == 2) {
                        $value = trim($keyval[1]);
                        switch (strtolower(trim($keyval[0]))) {
                            case 'plugin':
                                $plugin = $value;
                                break;
                            case 'verification-name':
                                $verification_name = $this->getValueByLanguage($value); // lang
                                break;
                            case 'verification-msg':
                                $verification_msg = $this->getValueByLanguage($value); // lang
                                break;
                            case 'image':
                                $image = $this->getValueByLanguage($value); // lang
                                break;
                            case 'image-width':
                                $image_width = $this->getValueByLanguage($value); // lang
                                break;
                            case 'image-height':
                                $image_height = $this->getValueByLanguage($value); // lang
                                break;
                            case 'desc':
                                $desc = $this->getValueByLanguage($value); // lang
                                break;
                            case 'verify-view':
                                $verify_view = $this->getValueByLanguage($value);
                                break;
                            case 'verify-levels':
                                $vl = explode(',', $this->getValueByLanguage($value));
                                $verify_levelss = array();
                                foreach ($vl as $l) {
                                    if (in_array(strtolower(trim($l)), array('new', 'edit', 'view'))) {
                                        $verify_levelss[] = strtolower(trim($l));
                                    }
                                }
                                $verify_levels = implode(',', $verify_levelss);
                                break;
                            case 'require-view':
                                $require_view = $this->getValueByLanguage($value);
                                break;
                            case 'return-admin':
                                $return_admin = $this->getValueByLanguage($value);
                                break;
                            case 'return-site':
                                $return_site = $this->getValueByLanguage($value);
                                break;
                            default:
                                $plugin_options[strtolower(trim($keyval[0]))] = $this->getValueByLanguage($value);
                        }
                    }
                }

                if ($plugin && $verification_name && $verify_view) {
                    $plugin_settings = 'return-site=' . ($return_site ? base64_encode($return_site) : '') . '&return-admin=' . ($return_admin ? base64_encode($return_admin) : '') . '&client=' . ($this->app->isClient('site') ? 0 : 1) . '&plugin=' . $plugin . '&verification_msg=' . urlencode($verification_msg) . '&verification_name=' . urlencode($verification_name) . '&verify_view=' . $verify_view . '&verify_levels=' . $verify_levels . '&require_view=' . $require_view . '&plugin_options=' . base64_encode($this->buildStr($plugin_options));

                    $verificationSessionKey = 'com_contentbuilderng.verify.' . $plugin . $verification_name;
                    $this->app->getSession()->remove($verificationSessionKey);
                    $this->app->getSession()->set($verificationSessionKey, $plugin_settings);

                    $link = Uri::root(true) . '/index.php?option=com_contentbuilderng&view=verify&plugin=' . urlencode($plugin) . '&verification_name=' . urlencode($verification_name) . '&format=raw';
                    PluginHelper::importPlugin('contentbuilderng_verify', $plugin);
                    $eventResult = $this->app->getDispatcher()->dispatch('onViewport', new \Joomla\CMS\Event\GenericEvent('onViewport', array($link, $plugin_settings)));
                    $viewport_result = implode('', array_filter((array) $eventResult->getArgument('result'), 'is_string'));

                    if ($viewport_result) {
                        $article->text = str_replace($matches[0][$i], $viewport_result, $article->text);
                    } else {
                        $article->text = str_replace($matches[0][$i], '<a class="cb_verification_link" href="' . $link . '">' . ($image && $image != 'none' ? '<img class="cb_verification_image" border="0" ' . ($image_width ? 'width="' . $image_width . '" ' : '') . '' . ($image_height ? 'height="' . $image_height . '" ' : '') . 'src="' . $image . '" alt="' . $desc . '" title="' . $desc . '"/>' : $desc) . '</a>', $article->text);
                    }
                } else {
                    $article->text = str_replace($matches[0][$i], '<span style="color:red;">WARNING: Verify plugin requires the options "plugin", "verification-name" and "verify-view". Please update your content template.</span>', $article->text);
                }

                $i++;
            }
        }

        return true;
    }

    /**
     * @param array<string, string> $query_array
     * @return string
     */
    private function buildStr($query_array)
    {
        $query_string = array();
        foreach ($query_array as $k => $v) {
            $query_string[] = $k . '=' . urlencode($v);
        }
        return join('&', $query_string);
    }
}
