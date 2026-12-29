<?php

declare(strict_types=1);

namespace CB\Component\Contentbuilderng\Tests\Unit\Plugin;

use PHPUnit\Framework\TestCase;

/**
 * Source checks for the PayPal verification plugin: TLS verification and
 * the payment checks shared by the return (PDT) and IPN flows.
 */
final class PaypalVerificationHardeningTest extends TestCase
{
    private static function source(string $relativePath): string
    {
        $source = \file_get_contents(\dirname(__DIR__, 4) . '/plugins/contentbuilderng_verify/paypal/' . $relativePath);
        self::assertIsString($source, 'Unable to read ' . $relativePath);

        return $source;
    }

    public function testCurlVerifiesThePaypalCertificate(): void
    {
        $source = self::source('src/Extension/Paypal.php');

        self::assertStringNotContainsString('CURLOPT_SSL_VERIFYPEER, false', $source);
        self::assertSame(2, \substr_count($source, 'curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);'));
        self::assertSame(2, \substr_count($source, 'curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 2);'));
    }

    public function testBothFlowsUseTheSharedPaymentCheck(): void
    {
        $source = self::source('src/Extension/Paypal.php');

        self::assertSame(2, \substr_count($source, 'if (!$this->isAcceptedPayment($keyarray)) {'));
        self::assertStringNotContainsString("\$keyarray['mc_gross'] !=", $source);
    }

    public function testPaymentCheckRequiresCompletedStatusReceiverAndUnusedTransaction(): void
    {
        $source = self::source('src/Extension/Paypal.php');

        self::assertStringContainsString("\$this->stringValue(\$data['payment_status'] ?? '') !== 'Completed'", $source);
        self::assertStringContainsString("foreach (['receiver_email', 'business'] as \$key)", $source);
        self::assertStringContainsString('strtolower(trim($this->business))', $source);
        self::assertStringContainsString("\$txnId !== '' && !\$this->isTransactionAlreadyUsed(\$txnId)", $source);
        self::assertStringContainsString("->from(\$db->quoteName('#__contentbuilderng_verifications'))", $source);
        self::assertStringContainsString("->where(\$db->quoteName('verification_date') . ' IS NOT NULL')", $source);
    }

    public function testProviderInjectsTheDatabase(): void
    {
        self::assertStringContainsString(
            '$plugin->setDatabase($container->get(DatabaseInterface::class));',
            self::source('services/provider.php')
        );
        self::assertStringContainsString(
            'implements SubscriberInterface, DatabaseAwareInterface',
            self::source('src/Extension/Paypal.php')
        );
    }
}
