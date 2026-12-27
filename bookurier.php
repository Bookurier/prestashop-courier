<?php

if (!defined('_PS_VERSION_')) {
    exit;
}

require_once __DIR__ . '/vendor/autoload.php';

use Bookurier\Awb\AutoAwbService;
use Bookurier\Awb\AwbRepository;
use Bookurier\Admin\Config\ConfigFormManager;
use Bookurier\Admin\Config\SamedayLockerRepository;
use Bookurier\Client\Bookurier\BookurierClient;
use Bookurier\Client\Sameday\SamedayClient;
use Bookurier\Client\Dpd\DpdClient;
use Bookurier\Client\Fan\FanClient;
use Bookurier\Checkout\SamedayLockerCheckoutHelper;
use Bookurier\Checkout\SamedayLockerSelectionRepository;
use Bookurier\Install\Installer;
use Bookurier\Install\Uninstaller;
use Bookurier\Logging\LoggerFactory;

class Bookurier extends CarrierModule
{
    const CONFIG_DRAGON_ENABLED = 'BOOKURIER_DRAGON_ENABLED';
    const CONFIG_DRAGON_API_KEY = 'BOOKURIER_DRAGON_API_KEY';
    const CONFIG_DRAGON_BRANCH_ID = 'BOOKURIER_DRAGON_BRANCH_ID';
    const CONFIG_DRAGON_COD_PAYMENT_TYPE = 'BOOKURIER_DRAGON_COD_PAYMENT_TYPE';
    const CONFIG_GLS_ENABLED = 'BOOKURIER_GLS_ENABLED';
    const CONFIG_GLS_ENV = 'BOOKURIER_GLS_ENV';
    const CONFIG_GLS_API_USERNAME = 'BOOKURIER_GLS_API_USERNAME';
    const CONFIG_GLS_API_PASSWORD = 'BOOKURIER_GLS_API_PASSWORD';
    const CONFIG_GLS_CLIENT_NUMBER = 'BOOKURIER_GLS_CLIENT_NUMBER';
    const CONFIG_GLS_PICKUP_NAME = 'BOOKURIER_GLS_PICKUP_NAME';
    const CONFIG_GLS_PICKUP_STREET = 'BOOKURIER_GLS_PICKUP_STREET';
    const CONFIG_GLS_PICKUP_CITY = 'BOOKURIER_GLS_PICKUP_CITY';
    const CONFIG_GLS_PICKUP_POSTCODE = 'BOOKURIER_GLS_PICKUP_POSTCODE';
    const CONFIG_GLS_PICKUP_PHONE = 'BOOKURIER_GLS_PICKUP_PHONE';
    const CONFIG_FAN_ENABLED = 'BOOKURIER_FAN_ENABLED';
    const CONFIG_FAN_API_USERNAME = 'BOOKURIER_FAN_API_USERNAME';
    const CONFIG_FAN_API_PASSWORD = 'BOOKURIER_FAN_API_PASSWORD';
    const CONFIG_FAN_CLIENT_ID = 'BOOKURIER_FAN_CLIENT_ID';
    const CONFIG_FAN_LENGTH = 'BOOKURIER_FAN_LENGTH';
    const CONFIG_FAN_WIDTH = 'BOOKURIER_FAN_WIDTH';
    const CONFIG_FAN_HEIGHT = 'BOOKURIER_FAN_HEIGHT';
    const CONFIG_DPD_ENABLED = 'BOOKURIER_DPD_ENABLED';
    const CONFIG_DPD_API_USERNAME = 'BOOKURIER_DPD_API_USERNAME';
    const CONFIG_DPD_API_PASSWORD = 'BOOKURIER_DPD_API_PASSWORD';
    const CONFIG_LOG_LEVEL = 'BOOKURIER_LOG_LEVEL';
    const CONFIG_SAMEDAY_ENV = 'BOOKURIER_SAMEDAY_ENV';
    const CONFIG_API_USER = 'BOOKURIER_API_USER';
    const CONFIG_API_PASSWORD = 'BOOKURIER_API_PASSWORD';
    const CONFIG_API_KEY = 'BOOKURIER_API_KEY';
    const CONFIG_DEFAULT_PICKUP_POINT = 'BOOKURIER_DEFAULT_PICKUP_POINT';
    const CONFIG_DEFAULT_SERVICE = 'BOOKURIER_DEFAULT_SERVICE';
    const CONFIG_SAMEDAY_ENABLED = 'BOOKURIER_SAMEDAY_ENABLED';
    const CONFIG_SAMEDAY_API_USERNAME = 'BOOKURIER_SAMEDAY_API_USERNAME';
    const CONFIG_SAMEDAY_API_PASSWORD = 'BOOKURIER_SAMEDAY_API_PASSWORD';
    const CONFIG_SAMEDAY_PICKUP_POINT = 'BOOKURIER_SAMEDAY_PICKUP_POINT';
    const CONFIG_SAMEDAY_PICKUP_POINTS_CACHE = 'BOOKURIER_SAMEDAY_PICKUP_POINTS_CACHE';
    const CONFIG_SAMEDAY_SERVICES_CACHE = 'BOOKURIER_SAMEDAY_SERVICES_CACHE';
    const CONFIG_SAMEDAY_PACKAGE_TYPE = 'BOOKURIER_SAMEDAY_PACKAGE_TYPE';
    const CONFIG_BOOKURIER_CARRIER_REFERENCE = 'BOOKURIER_BOOKURIER_CARRIER_REFERENCE';
    const CONFIG_CARRIER_REFERENCE = 'BOOKURIER_CARRIER_REFERENCE';
    const CONFIG_AUTO_AWB_ENABLED = 'BOOKURIER_AUTO_AWB_ENABLED';
    const CONFIG_AUTO_AWB_ALLOWED_STATUSES = 'BOOKURIER_AUTO_AWB_ALLOWED_STATUSES';
    const AWB_STATUS_CACHE_TTL_SECONDS = 900;

    const ACTION_SUBMIT_CONFIG = 'submitBookurierConfig';
    const ACTION_SYNC_LOCKERS = 'submitBookurierSyncLockers';

    private $logger;
    private $bookurierClient;
    private $samedayClient;
    private $fanClients = array();
    private $autoAwbService;
    private $renderedAdminAwbOrderId;

    public function __construct()
    {
        $this->name = 'bookurier';
        $this->tab = 'shipping_logistics';
        $this->version = '0.2.1';
        $this->author = 'Bookurier';
        $this->need_instance = 0;
        $this->bootstrap = true;
        $this->ps_versions_compliancy = array('min' => '1.7.0.0', 'max' => '9.99.99');
        $this->renderedAdminAwbOrderId = 0;

        parent::__construct();

        $this->displayName = $this->l('Bookurier Courier');
        $this->description = $this->l('Multi-courier shipping rules and AWB generation.');
    }

    public function install()
    {
        if (!parent::install()) {
            return false;
        }

        return (new Installer($this))->install();
    }

    public function uninstall()
    {
        if (!(new Uninstaller())->uninstall()) {
            return false;
        }

        return parent::uninstall();
    }

    public function getContent()
    {
        $this->ensureRequiredHooks();

        return (new ConfigFormManager($this))->handle();
    }

    public function hookDisplayBackOfficeHeader($params)
    {
        $this->ensureRequiredHooks();

        return '';
    }

    public function hookActionAdminControllerSetMedia($params)
    {
        if ((string) Tools::getValue('configure') !== $this->name) {
            return;
        }

        $this->context->controller->addCSS($this->_path . 'views/css/admin.css');
    }

    public function hookActionFrontControllerSetMedia($params)
    {
        if (!$this->isSamedayCheckoutEnabled()) {
            return;
        }

        $phpSelf = isset($this->context->controller->php_self) ? (string) $this->context->controller->php_self : '';
        if (!in_array($phpSelf, array('order', 'checkout'), true)) {
            return;
        }

        $this->context->controller->registerStylesheet(
            'bookurier-tomselect',
            'https://cdn.jsdelivr.net/npm/tom-select@2.3.1/dist/css/tom-select.css',
            array('server' => 'remote', 'priority' => 150)
        );

        $this->context->controller->registerJavascript(
            'bookurier-tomselect',
            'https://cdn.jsdelivr.net/npm/tom-select@2.3.1/dist/js/tom-select.complete.min.js',
            array('server' => 'remote', 'position' => 'bottom', 'priority' => 150)
        );

        $this->context->controller->addJS($this->_path . 'views/js/checkout-locker.js');
    }

    public function hookDisplayCarrierExtraContent($params)
    {
        if (!$this->isSamedayCheckoutEnabled()) {
            return '';
        }

        $checkoutHelper = new SamedayLockerCheckoutHelper();
        if (!$checkoutHelper->isLockerCarrierSelected($params, $this->context, (int) Configuration::get(self::CONFIG_CARRIER_REFERENCE))) {
            return '';
        }

        $idCart = (int) $this->context->cart->id;
        if ($idCart <= 0) {
            return '';
        }

        $lockerRepository = new SamedayLockerRepository();
        $lockers = $lockerRepository->getActiveForCheckout();
        if (empty($lockers)) {
            return '<p class="alert alert-warning">' . $this->l('No SameDay lockers available. Please contact the store administrator.') . '</p>';
        }

        $selectionRepository = new SamedayLockerSelectionRepository();
        $selectedLockerId = $selectionRepository->getLockerIdByCart($idCart);
        if ($selectedLockerId <= 0) {
            $selectedLockerId = $checkoutHelper->resolvePreferredLockerByDeliveryAddress($this->context, $lockerRepository, $lockers);
            if ($selectedLockerId > 0) {
                $selectionRepository->saveForCart($idCart, $selectedLockerId);
            }
        }
        $saveUrl = $this->context->link->getModuleLink($this->name, 'locker');

        $this->context->smarty->assign(array(
            'bookurier_locker_save_url' => $saveUrl,
            'bookurier_lockers' => $lockers,
            'bookurier_selected_locker_id' => $selectedLockerId,
        ));

        return $this->renderHookTemplate('carrier_extra.tpl');
    }

    public function hookActionValidateOrder($params)
    {
        if (!isset($params['cart']) || !isset($params['order'])) {
            return;
        }

        $cart = $params['cart'];
        $order = $params['order'];
        $idCart = (int) (is_object($cart) ? $cart->id : 0);
        $idOrder = (int) (is_object($order) ? $order->id : 0);
        if ($idCart <= 0 || $idOrder <= 0) {
            return;
        }

        $selectionRepository = new SamedayLockerSelectionRepository();
        $selectionRepository->assignOrder($idCart, $idOrder);

        $this->maybeGenerateAutoAwb($order, $idCart);
    }

    public function hookActionOrderStatusPostUpdate($params)
    {
        $order = $this->resolveOrderFromStatusParams($params);
        if ($order === null) {
            return;
        }

        $this->maybeGenerateAutoAwb($order, (int) $order->id_cart);
    }

    public function hookDisplayAdminOrderMain($params)
    {
        return $this->renderAdminAwbLink($params);
    }

    public function hookDisplayAdminOrder($params)
    {
        return $this->renderAdminAwbLink($params);
    }

    public function getOrderShippingCost($params, $shipping_cost)
    {
        return is_numeric($shipping_cost) ? (float) $shipping_cost : false;
    }

    public function getOrderShippingCostExternal($params)
    {
        return false;
    }

    public function resetClients()
    {
        $this->fanClients = array();
        $this->bookurierClient = null;
        $this->samedayClient = null;
        $this->autoAwbService = null;
    }

    public function getLogger()
    {
        if ($this->logger === null) {
            $level = (string) Configuration::get(self::CONFIG_LOG_LEVEL);
            $this->logger = LoggerFactory::create($this->name, $level !== '' ? $level : 'info');
        }

        return $this->logger;
    }

    public function getBookurierClient()
    {
        if ($this->bookurierClient === null) {
            $this->bookurierClient = new BookurierClient(
                (string) Configuration::get(self::CONFIG_API_USER),
                (string) Configuration::get(self::CONFIG_API_PASSWORD),
                $this->getLogger()
            );
        }

        return $this->bookurierClient;
    }

    public function getSamedayClient()
    {
        if ($this->samedayClient === null) {
            $environment = strtolower((string) Configuration::get(self::CONFIG_SAMEDAY_ENV)) === 'demo' ? 'demo' : 'prod';
            $this->samedayClient = new SamedayClient(
                (string) Configuration::get(self::CONFIG_SAMEDAY_API_USERNAME),
                (string) Configuration::get(self::CONFIG_SAMEDAY_API_PASSWORD),
                $environment,
                $this->getLogger()
            );
        }

        return $this->samedayClient;
    }

    public function getSamedayClientForOrder($order)
    {
        $shop = new Shop((int) $order->id_shop);
        if (!Validate::isLoadedObject($shop)) {
            throw new RuntimeException('Order shop is missing.');
        }

        return new SamedayClient(
            (string) Configuration::get(self::CONFIG_SAMEDAY_API_USERNAME, null, (int) $shop->id_shop_group, (int) $shop->id),
            (string) Configuration::get(self::CONFIG_SAMEDAY_API_PASSWORD, null, (int) $shop->id_shop_group, (int) $shop->id),
            (string) Configuration::get(self::CONFIG_SAMEDAY_ENV, null, (int) $shop->id_shop_group, (int) $shop->id),
            $this->getLogger()
        );
    }

    public function getDpdClientForOrder($order)
    {
        $shop = new Shop((int) $order->id_shop);
        if (!Validate::isLoadedObject($shop)) {
            throw new RuntimeException('Order shop is missing.');
        }
        return new DpdClient(
            (string) Configuration::get(self::CONFIG_DPD_API_USERNAME, null, (int) $shop->id_shop_group, (int) $shop->id),
            (string) Configuration::get(self::CONFIG_DPD_API_PASSWORD, null, (int) $shop->id_shop_group, (int) $shop->id)
        );
    }

    public function getDragonClientForOrder($order)
    {
        $shop = new Shop((int) $order->id_shop);
        if (!Validate::isLoadedObject($shop)) {
            throw new \RuntimeException('Order shop is missing.');
        }
        return new \Bookurier\Client\Dragon\DragonClient(
            (string) Configuration::get(self::CONFIG_DRAGON_API_KEY, null, (int) $shop->id_shop_group, (int) $shop->id)
        );
    }

    public function getGlsClientForOrder($order)
    {
        $shop = new Shop((int) $order->id_shop);
        if (!Validate::isLoadedObject($shop)) {
            throw new RuntimeException('Order shop is missing.');
        }
        return new \Bookurier\Client\Gls\GlsClient(
            (string) Configuration::get(self::CONFIG_GLS_API_USERNAME, null, (int) $shop->id_shop_group, (int) $shop->id),
            (string) Configuration::get(self::CONFIG_GLS_API_PASSWORD, null, (int) $shop->id_shop_group, (int) $shop->id),
            (string) Configuration::get(self::CONFIG_GLS_ENV, null, (int) $shop->id_shop_group, (int) $shop->id) ?: 'prod'
        );
    }

    public function getFanClientForOrder($order)
    {
        $shop = new Shop((int) $order->id_shop);
        if (!Validate::isLoadedObject($shop)) {
            throw new RuntimeException('Order shop is missing.');
        }
        $shopId = (int) $shop->id;
        if (!isset($this->fanClients[$shopId])) {
            $this->fanClients[$shopId] = new FanClient(
                (string) Configuration::get(self::CONFIG_FAN_API_USERNAME, null, (int) $shop->id_shop_group, $shopId),
                (string) Configuration::get(self::CONFIG_FAN_API_PASSWORD, null, (int) $shop->id_shop_group, $shopId),
                (int) Configuration::get(self::CONFIG_FAN_CLIENT_ID, null, (int) $shop->id_shop_group, $shopId)
            );
        }
        return $this->fanClients[$shopId];
    }

    private function isSamedayCheckoutEnabled()
    {
        return (int) Configuration::get(self::CONFIG_SAMEDAY_ENABLED) === 1;
    }

    public function isAutoAwbEnabled()
    {
        $value = Configuration::get(self::CONFIG_AUTO_AWB_ENABLED);
        if ($value === false || $value === null || $value === '') {
            return true;
        }

        return (int) $value === 1;
    }

    public function getAutoAwbAllowedStatusIds()
    {
        $statusIds = $this->parseStatusIds((string) Configuration::get(self::CONFIG_AUTO_AWB_ALLOWED_STATUSES));
        if (!empty($statusIds)) {
            return $statusIds;
        }

        return $this->getDefaultAutoAwbStatusIds();
    }

    public function generateAwbForOrderId($idOrder)
    {
        $order = new Order((int) $idOrder);
        if (!\Validate::isLoadedObject($order)) {
            throw new \RuntimeException('Order not found.');
        }

        $carrierReference = $this->resolveCarrierReference($order);
        if (!$this->isManagedCarrierReference($carrierReference)) {
            throw new \RuntimeException('Order carrier is not managed by Bookurier module.');
        }

        return $this->getAutoAwbService()->generateForOrder($order, (int) $order->id_cart, $carrierReference);
    }

    private function getAutoAwbService()
    {
        if ($this->autoAwbService === null) {
            $this->autoAwbService = new AutoAwbService($this);
        }

        return $this->autoAwbService;
    }

    private function maybeGenerateAutoAwb($order, $idCart)
    {
        if (!is_object($order) || !\Validate::isLoadedObject($order)) {
            return;
        }

        $carrierReference = $this->resolveCarrierReference($order);
        if (!$this->isManagedCarrierReference($carrierReference)) {
            return;
        }

        if (!$this->canAutoGenerateAwbForOrder($order)) {
            return;
        }

        try {
            $this->getAutoAwbService()->generateForOrder($order, (int) $idCart, $carrierReference);
        } catch (\Exception $exception) {
            $this->getLogger()->error('Automatic AWB generation failed.', array(
                'id_order' => (int) $order->id,
                'id_cart' => (int) $idCart,
                'carrier_reference' => $carrierReference,
                'message' => $exception->getMessage(),
            ));
        }
    }

    private function resolveOrderFromStatusParams($params)
    {
        if (isset($params['order']) && is_object($params['order']) && \Validate::isLoadedObject($params['order'])) {
            return $params['order'];
        }

        $idOrder = (int) ($params['id_order'] ?? 0);
        if ($idOrder <= 0) {
            return null;
        }

        $order = new Order($idOrder);

        return \Validate::isLoadedObject($order) ? $order : null;
    }

    private function resolveCarrierReference($order)
    {
        $idCarrier = (int) (is_object($order) ? $order->id_carrier : 0);
        if ($idCarrier <= 0) {
            return 0;
        }

        $carrier = new Carrier($idCarrier);
        if (!\Validate::isLoadedObject($carrier)) {
            return 0;
        }

        return (int) $carrier->id_reference;
    }

    private function isManagedCarrierReference($carrierReference)
    {
        $carrierReference = (int) $carrierReference;
        if ($carrierReference <= 0) {
            return false;
        }

        return in_array($carrierReference, array(
            (int) Configuration::get(self::CONFIG_BOOKURIER_CARRIER_REFERENCE),
            (int) Configuration::get(self::CONFIG_CARRIER_REFERENCE),
        ), true);
    }

    private function canAutoGenerateAwbForOrder($order)
    {
        if (!$this->isAutoAwbEnabled()) {
            return false;
        }

        $allowedStatusIds = $this->getAutoAwbAllowedStatusIds();
        if (empty($allowedStatusIds)) {
            return false;
        }

        $currentState = (int) (is_object($order) ? $order->current_state : 0);
        if ($currentState <= 0) {
            return false;
        }

        return in_array($currentState, $allowedStatusIds, true);
    }

    private function renderAdminAwbLink($params)
    {
        $idOrder = $this->resolveOrderIdFromHookParams($params);
        if ($idOrder <= 0) {
            return '';
        }

        if ((int) $this->renderedAdminAwbOrderId === $idOrder) {
            return '';
        }

        $order = new Order($idOrder);
        if (!\Validate::isLoadedObject($order)) {
            return '';
        }

        $carrierReference = $this->resolveCarrierReference($order);
        if (!$this->isManagedCarrierReference($carrierReference)) {
            return '';
        }

        $awb = (new AwbRepository())->findByOrderId($idOrder);
        $hasAwb = is_array($awb) && trim((string) ($awb['awb_code'] ?? '')) !== '';
        $awbStatus = is_array($awb) ? $this->resolveAwbStatusLabel($awb) : '';
        $courierNames = \Bookurier\Awb\Generator\AwbGeneratorFactory::availableAddressCouriers();
        $awbCourier = $hasAwb ? ($courierNames[$awb['courier']] ?? $awb['courier']) : '';
        if ($hasAwb && $awb['courier'] === 'sameday' && (int) $awb['locker_id'] > 0) {
            $awbCourier = 'Sameday Locker';
        }

        $attemptRepository = new \Bookurier\Awb\AttemptRepository();
        $attemptHistory = $attemptRepository->forOrder($idOrder);
        $blockedAttempt = $hasAwb ? null : $attemptRepository->blocked($idOrder);
        $outcomes = array(
            'pending' => $this->l('Needs verification'), 'uncertain' => $this->l('Needs verification'),
            'rejected' => $this->l('Refused'), 'error' => $this->l('Stopped'),
            'created' => $this->l('AWB created'), 'not_created' => $this->l('No AWB confirmed'),
        );
        foreach ($attemptHistory as &$attempt) {
            $attempt['courier_label'] = $attempt['delivery_type'] === 'locker'
                ? 'Sameday Locker' : ($courierNames[$attempt['courier']] ?? $attempt['courier']);
            $attempt['outcome_label'] = $outcomes[$attempt['status']] ?? $attempt['status'];
        }
        unset($attempt);
        $this->renderedAdminAwbOrderId = $idOrder;
        $manualGenerateUrl = (!$hasAwb && !$blockedAttempt && (!$this->isAutoAwbEnabled() || !empty($attemptHistory))) ? $this->buildAwbGenerateUrl($idOrder) : '';

        $this->context->smarty->assign(array(
            'bookurier_attempts' => $attemptHistory,
            'bookurier_blocked_attempt' => $blockedAttempt,
            'bookurier_resolve_url' => $this->context->link->getAdminLink('AdminModules') . '&configure=' . $this->name,
            'bookurier_resolve_token' => Tools::getAdminTokenLite('AdminModules'),
            'bookurier_awb_title' => $this->l('Bookurier AWB'),
            'bookurier_awb_courier_label' => $this->l('Courier'),
            'bookurier_awb_courier' => $awbCourier,
            'bookurier_awb_code_label' => $this->l('AWB'),
            'bookurier_awb_code' => $hasAwb ? (string) $awb['awb_code'] : '',
            'bookurier_awb_status_label' => $this->l('Status'),
            'bookurier_awb_status' => $awbStatus,
            'bookurier_awb_empty_label' => $this->l('AWB not generated yet.'),
            'bookurier_awb_error' => !$hasAwb && is_array($awb) ? (string) ($awb['error_message'] ?? '') : '',
            'bookurier_awb_download_label' => $this->l('Download AWB PDF'),
            'bookurier_awb_download_url' => $hasAwb ? $this->buildAwbDownloadUrl($idOrder) : '',
            'bookurier_awb_generate_label' => $this->l('Generate AWB'),
            'bookurier_awb_generating_label' => $this->l('Generating...'),
            'bookurier_awb_generate_url' => $manualGenerateUrl,
            'bookurier_awb_order_id' => (int) $idOrder,
            'bookurier_awb_is_legacy_ui' => version_compare(_PS_VERSION_, '1.7.8.0', '<'),
        ));

        return $this->renderHookTemplate('admin_order_awb.tpl');
    }

    private function renderHookTemplate($templateName)
    {
        $relativePath = 'views/templates/hook/' . ltrim((string) $templateName, '/');

        if (version_compare(_PS_VERSION_, '1.7.8.0', '<')) {
            return $this->display(__FILE__, $relativePath);
        }

        return $this->fetch('module:' . $this->name . '/' . $relativePath);
    }

    public function validateAwbDownloadToken($idOrder, $token)
    {
        return hash_equals($this->buildAwbDownloadToken($idOrder), (string) $token);
    }

    private function resolveOrderIdFromHookParams($params)
    {
        if (isset($params['id_order'])) {
            return (int) $params['id_order'];
        }

        if (isset($params['order']) && is_object($params['order']) && \Validate::isLoadedObject($params['order'])) {
            return (int) $params['order']->id;
        }

        return (int) Tools::getValue('id_order');
    }

    public function validateAwbGenerateToken($idOrder, $token)
    {
        return hash_equals($this->buildAwbGenerateToken($idOrder), (string) $token);
    }

    private function buildAwbDownloadUrl($idOrder)
    {
        return $this->context->link->getModuleLink($this->name, 'awbpdf', array(
            'id_order' => (int) $idOrder,
            'token' => $this->buildAwbDownloadToken($idOrder),
        ));
    }

    private function buildAwbGenerateUrl($idOrder)
    {
        return $this->context->link->getModuleLink($this->name, 'generateawb', array(
            'id_order' => (int) $idOrder,
            'token' => $this->buildAwbGenerateToken($idOrder),
        ));
    }

    private function buildAwbDownloadToken($idOrder)
    {
        return hash_hmac('sha256', 'download|' . (string) (int) $idOrder, _COOKIE_KEY_);
    }

    private function buildAwbGenerateToken($idOrder)
    {
        return hash_hmac('sha256', 'generate|' . (string) (int) $idOrder, _COOKIE_KEY_);
    }

    private function resolveAwbStatusLabel(array $awb)
    {
        $storedStatus = $this->formatStoredAwbStatus((string) ($awb['status'] ?? ''));
        $cachedStatus = $this->normalizeAwbStatusText((string) ($awb['panel_status'] ?? ''));
        $cachedCheckedAt = trim((string) ($awb['panel_status_checked_at'] ?? ''));
        $courier = strtolower(trim((string) ($awb['courier'] ?? '')));
        $awbCode = trim((string) ($awb['awb_code'] ?? ''));
        if ($awbCode === '') {
            return $cachedStatus !== '' ? $cachedStatus : $storedStatus;
        }

        if ($this->isAwbStatusCacheFresh($cachedCheckedAt)) {
            return $cachedStatus !== '' ? $cachedStatus : $storedStatus;
        }

        $idOrder = (int) ($awb['id_order'] ?? 0);
        try {
            $status = '';
            if ($courier === 'sameday') {
                $payload = $this->getSamedayClientForOrder(new Order($idOrder))->getAwbStatus($awbCode);
                $expeditionStatus = isset($payload['expeditionStatus']) && is_array($payload['expeditionStatus'])
                    ? $payload['expeditionStatus']
                    : array();
                $status = $this->normalizeAwbStatusText((string) ($expeditionStatus['statusLabel'] ?? $expeditionStatus['status'] ?? ''));
            }

            if ($courier === 'fan') {
                $status = $this->normalizeAwbStatusText($this->getFanClientForOrder(new Order($idOrder))->getAwbStatus($awbCode));
            }

            if ($courier === 'dragon') {
                $status = $this->normalizeAwbStatusText($this->getDragonClientForOrder(new Order($idOrder))->getAwbStatus($awbCode));
            }

            if ($courier === 'gls') {
                $status = $this->normalizeAwbStatusText($this->getGlsClientForOrder(new Order($idOrder))->getAwbStatus($awbCode));
            }

            if ($courier === 'dpd') {
                $status = $this->normalizeAwbStatusText($this->getDpdClientForOrder(new Order($idOrder))->getAwbStatus($awbCode));
            }

            if ($courier === 'bookurier' && $status === '') {
                $apiKey = trim((string) Configuration::get(self::CONFIG_API_KEY));
                if ($apiKey !== '') {
                    $payload = $this->getBookurierClient()->getAwbHistory($apiKey, $awbCode);
                    $status = $this->normalizeAwbStatusText((string) ($payload['status_name'] ?? ''));
                    if ($status === '' && isset($payload['data']) && is_array($payload['data']) && !empty($payload['data'])) {
                        $historyPayload = $payload['data'];
                        if (isset($historyPayload['status_name']) || isset($historyPayload['status']) || isset($historyPayload['statusLabel'])) {
                            $status = $this->normalizeAwbStatusText((string) (
                                $historyPayload['status_name']
                                ?? $historyPayload['status']
                                ?? $historyPayload['statusLabel']
                                ?? ''
                            ));
                        } else {
                            $lastStatus = end($historyPayload);
                            if (is_array($lastStatus)) {
                                $status = $this->normalizeAwbStatusText((string) (
                                    $lastStatus['status_name']
                                    ?? $lastStatus['status']
                                    ?? $lastStatus['statusLabel']
                                    ?? ''
                                ));
                            }
                        }
                    }
                }
            }

            if ($status !== '') {
                if ($idOrder > 0) {
                    (new AwbRepository())->savePanelStatus($idOrder, $status);
                }

                return $status;
            }

            if ($idOrder > 0) {
                (new AwbRepository())->touchPanelStatusCheck($idOrder);
            }
        } catch (\Exception $exception) {
            if ($idOrder > 0) {
                (new AwbRepository())->touchPanelStatusCheck($idOrder);
            }

            $this->getLogger()->warning('Could not fetch AWB status for BO panel.', array(
                'id_order' => (int) ($awb['id_order'] ?? 0),
                'courier' => $courier,
                'awb_code' => $awbCode,
                'message' => $exception->getMessage(),
            ));
        }

        return $cachedStatus !== '' ? $cachedStatus : $storedStatus;
    }

    private function formatStoredAwbStatus($status)
    {
        $status = strtolower(trim((string) $status));
        if ($status === 'created') {
            return $this->l('Created');
        }

        if ($status === 'error') {
            return $this->l('Error');
        }

        return $status !== '' ? ucfirst($status) : '';
    }

    private function normalizeAwbStatusText($status)
    {
        return trim((string) preg_replace('/\s+/', ' ', (string) $status));
    }

    private function isAwbStatusCacheFresh($checkedAt)
    {
        $checkedAt = trim((string) $checkedAt);
        if ($checkedAt === '') {
            return false;
        }

        $checkedTimestamp = strtotime($checkedAt);
        if ($checkedTimestamp === false) {
            return false;
        }

        $ttlSeconds = (int) self::AWB_STATUS_CACHE_TTL_SECONDS;
        if ($ttlSeconds <= 0) {
            return false;
        }

        return (time() - $checkedTimestamp) <= $ttlSeconds;
    }

    private function parseStatusIds($rawValue)
    {
        $rawValue = trim((string) $rawValue);
        if ($rawValue === '') {
            return array();
        }

        $parts = explode(',', $rawValue);
        $statusIds = array();
        foreach ($parts as $part) {
            $statusId = (int) trim((string) $part);
            if ($statusId > 0) {
                $statusIds[] = $statusId;
            }
        }

        $statusIds = array_values(array_unique($statusIds));
        sort($statusIds);

        return $statusIds;
    }

    private function getDefaultAutoAwbStatusIds()
    {
        $statusIds = array();
        foreach (array('PS_OS_PAYMENT', 'PS_OS_PREPARATION', 'PS_OS_SHIPPING') as $configKey) {
            $statusId = (int) Configuration::get($configKey);
            if ($statusId > 0) {
                $statusIds[] = $statusId;
            }
        }

        $statusIds = array_values(array_unique($statusIds));
        sort($statusIds);

        return $statusIds;
    }

    private function ensureRequiredHooks()
    {
        if (!method_exists($this, 'isRegisteredInHook')) {
            return;
        }

        foreach (array('actionValidateOrder', 'actionOrderStatusPostUpdate', 'displayAdminOrderMain', 'displayAdminOrder') as $hookName) {
            if (!$this->isRegisteredInHook($hookName)) {
                $this->registerHook($hookName);
            }
        }
    }
}
