<?php

/**
 * @version     6.0
 * @package     ContentBuilderNG
 * @author      Markus Bopp
 * @author      XDA+GIL
 * @link        https://breezingforms-ng.vcmb.fr
 * @copyright   Copyright © 2026 XDA+GIL
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 *
 * SPDX-License-Identifier: GPL-2.0-or-later
 */

namespace CB\Plugin\ContentbuilderngVerify\Paypal\Extension;

// No direct access
\defined('_JEXEC') or die('Restricted access');

use Joomla\CMS\Plugin\PluginHelper;
use Joomla\CMS\Plugin\CMSPlugin;
use Joomla\CMS\Event\GenericEvent as Event;
use Joomla\CMS\Language\Text;
use Joomla\Event\SubscriberInterface;
use Joomla\Registry\Registry;
use Joomla\CMS\Factory;
use Joomla\Database\DatabaseInterface;

final class Paypal extends CMSPlugin implements SubscriberInterface
{
    protected $autoloadLanguage = true;

    /** @var bool */
    private $test = false;
    /** @var string */
    private $url = 'https://www.paypal.com';
    /** @var string */
    private $business = '';
    /** @var string */
    private $token = '';
    /** @var string */
    private $locale = 'EN';
    /** @var string */
    private $curreny = 'USD';
    /** @var string */
    private $tax = '0';
    /** @var bool */
    private $ipn = false;
    /** @var string */
    private $item_number = '1';
    /** @var string */
    private $name = 'Item';
    /** @var int|string */
    private $amount = 0;
    /** @var string */
    private $cancel_url = '';

    /**
     * @param array<mixed> $config
     */
    public function __construct(array $config = [])
    {
        parent::__construct($config);

        /** @var \stdClass $plugin */
        $plugin = PluginHelper::getPlugin('contentbuilderng_verify', 'paypal');
        $pluginParams = (new Registry())->loadString($plugin->params);

        if ($pluginParams->def('test', 0)) {
            $this->test = true;
            $this->business = $this->stringValue($pluginParams->def('test_business', ''));
            $this->token = $this->stringValue($pluginParams->def('test_token', ''));
            $this->url = 'https://www.sandbox.paypal.com';
        } else {
            $this->business = $this->stringValue($pluginParams->def('business', ''));
            $this->token = $this->stringValue($pluginParams->def('token', ''));
        }
    }

    private function stringValue(mixed $value): string
    {
        return is_scalar($value) ? (string) $value : '';
    }

    /** @return array<string, string> */
    #[\Override]
    public static function getSubscribedEvents(): array
    {
        return [
            'onViewport' => 'onViewport',
            'onSetup' => 'onSetup',
            'onForward' => 'onForward',
            'onVerify' => 'onVerify',
        ];
    }

    /**
     * Will be called in the content element (article or record)
     * If the return is not empty, it will render the returned value.
     *
     * By that things like coupon codes may be implemented.
     *
     * @return string empty for nothing (default) or a string to render instead of the default
     */
    public function onViewport(Event $event): string
    {
        $args = array_values($event->getArguments());
        $link = (string) ($args[0] ?? '');
        $plugin_settings = (string) ($args[1] ?? '');

        return '';
    }

    /**
     * Will always be called by the verifier
     *
     * @return string empty if everything is ok, else a message describing the problem
     */
    public function onSetup(Event $event): string
    {
        $args = array_values($event->getArguments());
        $return_url = (string) ($args[0] ?? '');
        $options = isset($args[1]) && is_array($args[1]) ? $args[1] : [];

        $pluginOptions = isset($options['plugin_options']) && is_array($options['plugin_options'])
            ? array_map($this->stringValue(...), $options['plugin_options'])
            : [];

        if (isset($pluginOptions['amount']) && is_numeric($pluginOptions['amount'])) {
            $this->amount = $pluginOptions['amount'];
            $this->name = $this->stringValue($options['verification_name'] ?? '');
            $this->locale = isset($pluginOptions['locale']) && $pluginOptions['locale'] ? strtoupper($pluginOptions['locale']) : 'EN';
            $this->curreny = isset($pluginOptions['currency-code']) && $pluginOptions['currency-code'] ? strtoupper($pluginOptions['currency-code']) : 'USD';
            $this->tax = isset($pluginOptions['tax']) && $pluginOptions['tax'] ? $pluginOptions['tax'] : '0';
            $this->ipn = isset($pluginOptions['use-ipn']) && $pluginOptions['use-ipn'] == 'true' ? true : false;
            $this->item_number = isset($pluginOptions['item-number']) && $pluginOptions['item-number'] ? $pluginOptions['item-number'] : '1';
            $this->cancel_url = htmlspecialchars(isset($pluginOptions['cancel-url']) && $pluginOptions['cancel-url'] ? $pluginOptions['cancel-url'] : str_replace('&verify=1', '', $return_url), ENT_QUOTES, 'UTF-8');
        } else {
            return Text::_('PLG_CONTENTBUILDERNG_VERIFY_PAYPAL_AMOUNT_REQUIRED');
        }
        return '';
    }

    /**
     * Will be called on forward, right after setup IF there is no verification yet
     *
     */
    public function onForward(Event $event): void
    {
        $args = array_values($event->getArguments());
        $return_url = (string) ($args[0] ?? '');
        $options = isset($args[1]) && is_array($args[1]) ? $args[1] : [];

        ob_end_clean();

        echo '
        <html>
        <head></head>
        <body>' . "\n";

        $html = 'Please wait while we process your request...';
        $html .= "<form name=\"cb_paypal_form\" action=\"" . $this->url . "/cgi-bin/webscr\" method=\"post\">" . "\n";
        $html .= "<input type=\"hidden\" name=\"cmd\" value=\"_xclick\"/>" . "\n";
        $html .= "<input type=\"hidden\" name=\"business\" value=\"" . $this->business . "\"/>" . "\n";
        $html .= "<input type=\"hidden\" name=\"item_name\" value=\"" . $this->name . "\"/>" . "\n";
        $html .= "<input type=\"hidden\" name=\"item_number\" value=\"" . $this->item_number . "\"/>" . "\n";
        $html .= "<input type=\"hidden\" name=\"amount\" value=\"" . $this->amount . "\"/>" . "\n";
        $html .= "<input type=\"hidden\" name=\"tax\" value=\"" . $this->tax . "\"/>" . "\n";
        $html .= "<input type=\"hidden\" name=\"no_shipping\" value=\"1\"/>" . "\n";
        $html .= "<input type=\"hidden\" name=\"no_note\" value=\"1\"/>" . "\n";
        if ($this->ipn) {
            $html .= "<input type=\"hidden\" name=\"notify_url\" value=\"" . $return_url . '&paypal_ipn=true' . "\"/>" . "\n";
            if ($this->test) {
                $html .= "<input type=\"hidden\" name=\"test_ipn\" value=\"1\"/>" . "\n";
            }
        }
        $html .= "<input type=\"hidden\" name=\"return\" value=\"" . $return_url . "\"/>" . "\n";
        $html .= "<input type=\"hidden\" name=\"cancel_return\" value=\"" . $this->cancel_url . "\"/>" . "\n";
        $html .= "<input type=\"hidden\" name=\"rm\" value=\"2\"/>" . "\n";
        $html .= "<input type=\"hidden\" name=\"lc\" value=\"" . $this->locale . "\"/>" . "\n";
        $html .= "<input type=\"hidden\" name=\"currency_code\" value=\"" . $this->curreny . "\"/>" . "\n";
        $html .= '</form>' . "\n";
        $html .= '<script type="text/javascript">document.cb_paypal_form.submit();</script>' . "\n";

        echo $html;

        echo '</body>
        </html>
        ' . "\n";
        exit;
    }

    /**
     * Will be called on verification
     *
     * @return mixed boolean false on errors or an array with the payment data
     */
    public function onVerify(Event $event)
    {
        $args = array_values($event->getArguments());
        $return_url = (string) ($args[0] ?? '');
        $options = isset($args[1]) && is_array($args[1]) ? $args[1] : [];

        // the paypal_ipn parameter has been attached in onForward
        // so if PayPal returns with this parameter we should use verification through IPN
        if ($this->ipn && Factory::getApplication()->getInput()->get('paypal_ipn', '', 'string') == 'true') {
            return $this->verifyIpn($return_url, $options);
        }

        $auth_token = $this->token;

        $paypal = 'https://www.paypal.com';
        if ($this->test) {
            $paypal = 'https://www.sandbox.paypal.com';
        }

        $req = 'cmd=_notify-synch';

        $tx_token = Factory::getApplication()->getInput()->get('tx', 0, 'string');
        $req .= "&tx=" . urlencode($this->stringValue($tx_token)) . "&at=" . urlencode($auth_token);

        $header = "POST /cgi-bin/webscr HTTP/1.0\r\n";
        $header .= "Content-Type: application/x-www-form-urlencoded\r\n";
        $header .= "Content-Length: " . strlen($req) . "\r\n\r\n";

        if (function_exists('curl_init')) {
            $ch = curl_init();

            if ($ch === false) {
                return false;
            }

            curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
            curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 2);
            curl_setopt($ch, CURLOPT_URL, $paypal . '/cgi-bin/webscr');
            curl_setopt($ch, CURLOPT_POST, true);
            curl_setopt($ch, CURLOPT_POSTFIELDS, $req);

            ob_start();
            curl_exec($ch);
            $res = ob_get_contents();
            curl_close($ch);
            ob_end_clean();
        } else {
            // try fsockopen
            $fp = fsockopen($paypal, 80, $errno, $errstr, 30);
            $res = '';

            if ($fp !== false) {
                fputs($fp, $header . $req);
                $headerdone = false;
                while (($line = fgets($fp, 1024)) !== false) {
                    if (strcmp($line, "\r\n") == 0) {
                        $headerdone = true;
                    } elseif ($headerdone) {
                        $res .= $line;
                    }
                }
                fclose($fp);
            }
        }

        $lines = explode("\n", $res);
        $keyarray = array();

        if (strcmp($lines[0], "SUCCESS") == 0) {
            for ($i = 1; $i < count($lines); $i++) {
                if ($lines[$i] != "") {
                    list($key, $val) = explode("=", $lines[$i]);
                    $keyarray[urldecode($key)] = urldecode($val);
                }
            }

            if (!$this->isAcceptedPayment($keyarray)) {
                return false;
            } else {
                return array(
                    'tx' => $tx_token,
                    'msg' => '',
                    'is_test' => $this->test ? 1 : 0,
                    'data' => $keyarray
                );
            }
        }

        return false;
    }

    /**
     *
     * @param string $return_url
     * @param array<mixed> $options
     * @return mixed boolean false on error, else an array with information about the payment
     */
    public function verifyIpn($return_url, $options)
    {

        $return = false;

        $auth_token = $this->token;

        $paypal = 'https://www.paypal.com';
        if ($this->test) {
            $paypal = 'https://www.sandbox.paypal.com';
        }

        $req = 'cmd=_notify-validate';

        $tx_token = Factory::getApplication()->getInput()->get('txn_id', 0, 'string');

        $keyarray = array();
        $postback = $_REQUEST;

        foreach ($postback as $key => $value) {
            $value = urlencode(stripslashes($this->stringValue($value)));
            $req .= "&$key=$value";
        }

        $header = "POST /cgi-bin/webscr HTTP/1.0\r\n";
        $header .= "Content-Type: application/x-www-form-urlencoded\r\n";
        $header .= "Content-Length: " . strlen($req) . "\r\n\r\n";

        $pointer = null;
        $res = '';

        if (function_exists('curl_init')) {
            $ch = curl_init();

            if ($ch === false) {
                return false;
            }

            $pointer = $ch;
            curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
            curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 2);
            curl_setopt($ch, CURLOPT_URL, $paypal . '/cgi-bin/webscr');
            curl_setopt($ch, CURLOPT_POST, true);
            curl_setopt($ch, CURLOPT_POSTFIELDS, $req);

            ob_start();
            curl_exec($ch);
            $res = ob_get_contents();
        } else {
            // try fsockopen
            $fp = fsockopen($paypal, 80, $errno, $errstr, 30);
            $pointer = $fp;

            if ($fp !== false) {
                fputs($fp, $header . $req);
                $headerdone = false;
                while (($line = fgets($fp, 1024)) !== false) {
                    if (strcmp($line, "\r\n") == 0) {
                        $headerdone = true;
                    } elseif ($headerdone) {
                        $res .= $line;
                    }
                }
            }
        }

        $lines = explode("\n", $res);

        if (strcmp($lines[0], "VERIFIED") == 0) {
            foreach ($postback as $key => $value) {
                $keyarray[$key] = $value;
            }

            if (!$this->isAcceptedPayment($keyarray)) {
                // not good
            } else {
                $return = array(
                    'tx' => $tx_token,
                    'exit' => true,
                    'header' => 'Status: 200 OK',
                    'msg' => '',
                    'is_test' => $this->test ? 1 : 0,
                    'data' => $keyarray
                );
            }
        }

        // should be kept open until sending the status headers
        if (function_exists('curl_init')) {
            if ($pointer instanceof \CurlHandle) {
                curl_close($pointer);
            }
            ob_end_clean();
        } elseif (is_resource($pointer)) {
            fclose($pointer);
        }

        return $return;
    }

    /**
     * A payment is accepted only when it is completed, paid to the configured
     * account, for the expected amount and currency, and not already used.
     *
     * @param array<mixed> $data
     */
    private function isAcceptedPayment(array $data): bool
    {
        if ($this->stringValue($data['payment_status'] ?? '') !== 'Completed') {
            return false;
        }

        if (!$this->isConfiguredReceiver($data)) {
            return false;
        }

        if (
            !isset($data['mc_gross'], $data['mc_currency'])
            || round(floatval($data['mc_gross']), 2) !== round(floatval($this->amount) + floatval($this->tax), 2)
            || $this->stringValue($data['mc_currency']) !== strtoupper($this->curreny)
        ) {
            return false;
        }

        $txnId = $this->stringValue($data['txn_id'] ?? '');

        return $txnId !== '' && !$this->isTransactionAlreadyUsed($txnId);
    }

    /**
     * @param array<mixed> $data
     */
    private function isConfiguredReceiver(array $data): bool
    {
        $account = strtolower(trim($this->business));

        if ($account === '') {
            return false;
        }

        foreach (['receiver_email', 'business'] as $key) {
            if (strtolower(trim($this->stringValue($data[$key] ?? ''))) === $account) {
                return true;
            }
        }

        return false;
    }

    /**
     * The transaction id is stored with the data of a completed verification.
     */
    private function isTransactionAlreadyUsed(string $txnId): bool
    {
        $db = Factory::getContainer()->get(DatabaseInterface::class);
        $needle = '&' . urlencode('txn_id') . '=' . urlencode($txnId) . '&';
        $query = $db->getQuery(true)
            ->select('COUNT(*)')
            ->from($db->quoteName('#__contentbuilderng_verifications'))
            ->where($db->quoteName('plugin') . ' = ' . $db->quote('paypal'))
            ->where($db->quoteName('verification_date') . ' IS NOT NULL')
            ->where('LOCATE(' . $db->quote($needle) . ", CONCAT('&', " . $db->quoteName('verification_data') . ", '&')) > 0");
        $db->setQuery($query);

        return (int) $db->loadResult() > 0;
    }
}
