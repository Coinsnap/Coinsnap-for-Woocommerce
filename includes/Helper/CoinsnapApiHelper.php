<?php

declare(strict_types=1);
namespace Coinsnap\WC\Helper;

use Coinsnap\Client\Invoice;
use Coinsnap\Client\Server;
use Coinsnap\Client\Store;
use Coinsnap\Client\StorePaymentMethod;
use Coinsnap\Client\Webhook;
use Coinsnap\Result\AbstractStorePaymentMethodResult;
use Coinsnap\Result\ServerInfo;
use Coinsnap\WC\Admin\Notice;

class CoinsnapApiHelper {
    const PM_CACHE_KEY = 'coinsnap_payment_methods';
    const PM_CLASS_NAME_PREFIX = 'COINSNAP_';
    
    public $configured = false;
    public $url;
    public $apiKey;
    public $storeId;
    public $webhook;

    public function __construct() {
        if ( $config = self::getConfig() ) {
            $this->url = $config['url'];
            $this->apiKey = $config['api_key'];
            $this->storeId = $config['store_id'];
            $this->webhook = $config['webhook'];
            $this->configured = true;
        }
    }
    
    public static function getConfig(): array {
        $url = (get_option('coinsnap_provider')!=='btcpay')? COINSNAP_SERVER_URL : get_option('btcpay_server_url');
        $api_key = (get_option('coinsnap_provider')!=='btcpay')? get_option('coinsnap_api_key') : get_option('btcpay_api_key');
        $store_id = (get_option('coinsnap_provider')!=='btcpay')? get_option('coinsnap_store_id', null) : get_option('btcpay_store_id', null);
        $webhook = CoinsnapApiWebhook::getStored();
        
        if($url && $api_key) {
            return [
                'url' => rtrim( $url, '/' ),
                'api_key' => $api_key,
                'store_id' => $store_id,
		'webhook' => $webhook
            ];
        } 
        else {
            return [];
        }
    }
    
    // The payment server's own reason for refusing a call (the "message" of its error reply), as plain text
    // of at most 200 characters; '' when there is none. For the log and for wp-admin only, never for buyers.
    public static function apiReason(\Throwable $e): string {
        if (!($e instanceof \Coinsnap\Exception\RequestException) || !method_exists($e, 'getResponseBody')) {
            return '';
        }
        $data = json_decode(html_entity_decode((string) $e->getResponseBody(), ENT_QUOTES), true);
        if (!is_array($data)) {
            return '';
        }
        $reason = $data['message'] ?? ($data['errors'][0]['message'] ?? ($data['error'] ?? ($data[0]['message'] ?? '')));
        if (!is_string($reason)) {
            return '';
        }
        $reason = trim((string) preg_replace('/\s+/', ' ', wp_strip_all_tags($reason)));
        return function_exists('mb_substr') ? mb_substr($reason, 0, 200) : substr($reason, 0, 200);
    }

    // "HTTP 400: Webhook URL must be a valid HTTPS URL." for a refused call; a fixed text when the server
    // could not be reached. Contains no key, secret or request data.
    public static function apiErrorText(\Throwable $e): string {
        if (!($e instanceof \Coinsnap\Exception\RequestException)) {
            return __('the payment server could not be reached', 'coinsnap-for-woocommerce');
        }
        $reason = self::apiReason($e);
        return 'HTTP ' . (int) $e->getCode() . ($reason !== '' ? ': ' . $reason : '');
    }

    public static function checkApiConnection(string $apiUrl = null,string $storeId = null,string $apiKey = null): bool {
        $config = [];

	if ($apiUrl && $apiKey && $storeId) {
            $config['url'] = $apiUrl;
            $config['store_id'] = $storeId;
            $config['api_key'] = $apiKey;
	}
        else {
            $config = self::getConfig();
	}
        
        if ($config) {
            $client = new Store($config['url'], $config['api_key']);            
            $store = $client->getStore($config['store_id']);
            
            if ($store->getData()['code'] === 200) {
                return true;
            }
        }
        return false;
    }
    
   public static function getApiConnectionSettings() {
        if ($config = self::getConfig()) {
            $client = new Store($config['url'], $config['api_key']);
            $store = $client->getStore($config['store_id']);
            if ($store->getData()['code'] === 200){ 
                return (array)$store;
            }
            else {
                return array('result' => false, 'error' => 'Coinsnap server is not available');
            }
        }
        return array('result' => false, 'error' => 'Plugin is not configured');
    }

    public static function getServerInfo(): ?ServerInfo {
		if ($config = self::getConfig()) {
			try {
				$client = new Server( $config['url'], $config['api_key'] );
				return $client->getInfo();
			} catch (\Throwable $e) {
				Logger::debug('Error fetching server info: ' . $e->getMessage(), true);
				return null;
			}
		}

		return null;
	}

    //  List supported payment methods by Coinsnap Server.
    public static function supportedPaymentMethods(): array {
		$paymentMethods = [];

		// Use transients API to cache pm for a few minutes to avoid too many requests to Coinsnap Server.
		if ($cachedPaymentMethods = get_transient(self::PM_CACHE_KEY)) {
			return $cachedPaymentMethods;
		}

		if ($config = self::getConfig()) {
			$client = new StorePaymentMethod($config['url'], $config['api_key']);
			if ($storeId = get_option('coinsnap_store_id')) {
				try {
					$pmResult = $client->getPaymentMethods($storeId);
					/** @var AbstractStorePaymentMethodResult $pm */
					foreach ($pmResult as $pm) {
						if ($pm->isEnabled() && $pmName = $pm->getData()['paymentMethod'] )  {
							// Convert - to _ and escape value for later use in gateway class generator.
							$symbol = sanitize_html_class(str_replace('-', '_', $pmName));
							$paymentMethods[] = [
								'symbol' => $symbol,
								'className' => self::PM_CLASS_NAME_PREFIX . $symbol
							];
						}
					}
				} catch (\Throwable $e) {
					$exceptionPM = 'Exception loading payment methods: ' . $e->getMessage();
					Logger::debug( $exceptionPM, true);
					Notice::addNotice('error', $exceptionPM);
				}
			}
		}

		// Store payment methods into cache.
		set_transient( self::PM_CACHE_KEY, $paymentMethods,5 * MINUTE_IN_SECONDS );

		return $paymentMethods;
	}

	//  Deletes local cache of supported payment methods.
	public static function clearSupportedPaymentMethodsCache(): void {
		delete_transient( self::PM_CACHE_KEY );
	}

	//  Returns Coinsnap Server invoice url.
	public function getInvoiceRedirectUrl($invoiceId): ?string {
		if ($this->configured) {
			return $this->url . '/i/' . urlencode($invoiceId);
		}
		return null;
	}

	//  Check webhook signature to be a valid request.
	//  $headers: lowercase header name => value. Only the header that matches the configured provider is accepted.
	public function validWebhookRequest(array $headers, string $requestData): bool {
            $secret = is_array($this->webhook) && is_string($this->webhook['secret'] ?? null) ? $this->webhook['secret'] : '';
            if (!$this->configured || $secret === '') {
                return false;
            }
            if (get_option('coinsnap_provider') === 'btcpay') {
                return Webhook::isIncomingWebhookRequestValid($requestData, (string) ($headers['btcpay-sig'] ?? ''), $secret);
            }
            // Only the timestamped header: the old X-Coinsnap-Sig has no time in it, so a captured webhook could be replayed forever.
            return Webhook::isTimestampedSignatureValid($requestData, (string) ($headers['x-coinsnap-signature'] ?? ''), $secret);
	}

	//  Checks if the provided API config already exists in options table.
	public static function apiCredentialsExist(string $apiUrl, string $apiKey, string $storeId): bool {
            if ($config = self::getConfig()) {
                if ($config['url'] === $apiUrl && $config['api_key'] === $apiKey && $config['store_id'] === $storeId){
                    return true;
		}
            }
            return false;
	}

	//  Checks if a given invoice id has status of fully paid (settled) or paid late.
	public static function invoiceIsFullyPaid(string $invoiceId): bool {
		if ($config = self::getConfig()) {
			$client = new Invoice($config['url'], $config['api_key']);
			try {
				$invoice = $client->getInvoice($config['store_id'], $invoiceId);
				return $invoice->isFullyPaid() || $invoice->isPaidLate();
			} catch (\Throwable $e) {
				Logger::debug('Exception while checking if invoice settled '. $invoiceId . ': ' . $e->getMessage());
			}
		}

		return false;
	}
}
