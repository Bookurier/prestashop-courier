<?php

namespace Bookurier\Admin\Config;

class ConfigSaveHandler
{
    private $module;

    private $pickupPointSyncService;

    private $serviceOptionsProvider;

    public function __construct(
        $module,
        ?SamedayPickupPointSyncService $pickupPointSyncService = null,
        ?BookurierServiceOptionsProvider $serviceOptionsProvider = null
    ) {
        $this->module = $module;
        $this->pickupPointSyncService = $pickupPointSyncService ?: new SamedayPickupPointSyncService($module);
        $this->serviceOptionsProvider = $serviceOptionsProvider ?: new BookurierServiceOptionsProvider();
    }

    public function handle()
    {
        $apiUser = trim((string) \Tools::getValue(\Bookurier::CONFIG_API_USER, \Configuration::get(\Bookurier::CONFIG_API_USER)));
        $apiPasswordInput = (string) \Tools::getValue(\Bookurier::CONFIG_API_PASSWORD, '');
        $apiPassword = $apiPasswordInput !== '' ? $apiPasswordInput : (string) \Configuration::get(\Bookurier::CONFIG_API_PASSWORD);
        $apiKey = trim((string) \Tools::getValue(\Bookurier::CONFIG_API_KEY, \Configuration::get(\Bookurier::CONFIG_API_KEY)));
        $defaultPickupPoint = (int) \Tools::getValue(\Bookurier::CONFIG_DEFAULT_PICKUP_POINT, \Configuration::get(\Bookurier::CONFIG_DEFAULT_PICKUP_POINT));
        $defaultService = (int) \Tools::getValue(\Bookurier::CONFIG_DEFAULT_SERVICE, \Configuration::get(\Bookurier::CONFIG_DEFAULT_SERVICE));
        $autoAwbEnabled = (int) \Tools::getValue(
            \Bookurier::CONFIG_AUTO_AWB_ENABLED,
            \Configuration::get(\Bookurier::CONFIG_AUTO_AWB_ENABLED)
        );
        $autoAwbStatusIds = $this->resolveAutoAwbStatusIdsFromRequest();

        $samedayEnabled = (int) \Tools::getValue(\Bookurier::CONFIG_SAMEDAY_ENABLED, \Configuration::get(\Bookurier::CONFIG_SAMEDAY_ENABLED));
        $samedayUser = trim((string) \Tools::getValue(\Bookurier::CONFIG_SAMEDAY_API_USERNAME, \Configuration::get(\Bookurier::CONFIG_SAMEDAY_API_USERNAME)));
        $samedayPasswordInput = (string) \Tools::getValue(\Bookurier::CONFIG_SAMEDAY_API_PASSWORD, '');
        $samedayPassword = $samedayPasswordInput !== '' ? $samedayPasswordInput : (string) \Configuration::get(\Bookurier::CONFIG_SAMEDAY_API_PASSWORD);
        $samedayEnv = $this->normalizeSamedayEnvironment((string) \Tools::getValue(\Bookurier::CONFIG_SAMEDAY_ENV, \Configuration::get(\Bookurier::CONFIG_SAMEDAY_ENV)));
        $samedayPickupPoint = (int) \Tools::getValue(
            \Bookurier::CONFIG_SAMEDAY_PICKUP_POINT,
            (int) \Configuration::get(\Bookurier::CONFIG_SAMEDAY_PICKUP_POINT)
        );
        $samedayPackageType = (int) \Tools::getValue(
            \Bookurier::CONFIG_SAMEDAY_PACKAGE_TYPE,
            (int) \Configuration::get(\Bookurier::CONFIG_SAMEDAY_PACKAGE_TYPE)
        );

        $dpdEnabled = (int) \Tools::getValue(\Bookurier::CONFIG_DPD_ENABLED, \Configuration::get(\Bookurier::CONFIG_DPD_ENABLED));
        $dpdUser = trim((string) \Tools::getValue(\Bookurier::CONFIG_DPD_API_USERNAME, \Configuration::get(\Bookurier::CONFIG_DPD_API_USERNAME)));
        $dpdPasswordInput = (string) \Tools::getValue(\Bookurier::CONFIG_DPD_API_PASSWORD, '');
        $dpdPassword = $dpdPasswordInput !== '' ? $dpdPasswordInput : (string) \Configuration::get(\Bookurier::CONFIG_DPD_API_PASSWORD);

        $fanEnabled = (int) \Tools::getValue(\Bookurier::CONFIG_FAN_ENABLED, \Configuration::get(\Bookurier::CONFIG_FAN_ENABLED));
        $fanUser = trim((string) \Tools::getValue(\Bookurier::CONFIG_FAN_API_USERNAME, \Configuration::get(\Bookurier::CONFIG_FAN_API_USERNAME)));
        $fanPasswordInput = (string) \Tools::getValue(\Bookurier::CONFIG_FAN_API_PASSWORD, '');
        $fanPassword = $fanPasswordInput !== '' ? $fanPasswordInput : (string) \Configuration::get(\Bookurier::CONFIG_FAN_API_PASSWORD);
        $fanClientId = trim((string) \Tools::getValue(\Bookurier::CONFIG_FAN_CLIENT_ID, \Configuration::get(\Bookurier::CONFIG_FAN_CLIENT_ID)));
        $fanDimensions = array();
        foreach (array(\Bookurier::CONFIG_FAN_LENGTH, \Bookurier::CONFIG_FAN_WIDTH, \Bookurier::CONFIG_FAN_HEIGHT) as $key) {
            $fanDimensions[$key] = trim((string) \Tools::getValue($key, \Configuration::get($key)));
        }

        $glsEnabled = (int) \Tools::getValue(\Bookurier::CONFIG_GLS_ENABLED, \Configuration::get(\Bookurier::CONFIG_GLS_ENABLED));
        $glsPasswordInput = (string) \Tools::getValue(\Bookurier::CONFIG_GLS_API_PASSWORD, '');
        $glsPassword = $glsPasswordInput !== '' ? $glsPasswordInput : (string) \Configuration::get(\Bookurier::CONFIG_GLS_API_PASSWORD);
        $glsEnvironment = (string) \Tools::getValue(\Bookurier::CONFIG_GLS_ENV, \Configuration::get(\Bookurier::CONFIG_GLS_ENV) ?: 'prod');
        $glsFields = array();
        foreach (array(
            \Bookurier::CONFIG_GLS_API_USERNAME, \Bookurier::CONFIG_GLS_CLIENT_NUMBER,
            \Bookurier::CONFIG_GLS_PICKUP_NAME, \Bookurier::CONFIG_GLS_PICKUP_STREET,
            \Bookurier::CONFIG_GLS_PICKUP_CITY, \Bookurier::CONFIG_GLS_PICKUP_POSTCODE,
            \Bookurier::CONFIG_GLS_PICKUP_PHONE,
        ) as $key) {
            $glsFields[$key] = trim((string) \Tools::getValue($key, \Configuration::get($key)));
        }

        $dragonEnabled = (int) \Tools::getValue(\Bookurier::CONFIG_DRAGON_ENABLED, \Configuration::get(\Bookurier::CONFIG_DRAGON_ENABLED));
        $dragonKeyInput = trim((string) \Tools::getValue(\Bookurier::CONFIG_DRAGON_API_KEY, ''));
        $dragonKey = $dragonKeyInput !== '' ? $dragonKeyInput : (string) \Configuration::get(\Bookurier::CONFIG_DRAGON_API_KEY);
        $dragonBranch = trim((string) \Tools::getValue(\Bookurier::CONFIG_DRAGON_BRANCH_ID, \Configuration::get(\Bookurier::CONFIG_DRAGON_BRANCH_ID)));
        $dragonCodType = (string) \Tools::getValue(\Bookurier::CONFIG_DRAGON_COD_PAYMENT_TYPE, \Configuration::get(\Bookurier::CONFIG_DRAGON_COD_PAYMENT_TYPE) ?: 'cash');

        $errors = array();
        if ($dragonEnabled === 1) {
            if ($dragonKey === '' || preg_match('/[\r\n]/', $dragonKey)) {
                $errors[] = $this->t('A valid Dragon API key is required.');
            }
            if ($dragonBranch !== '' && (!preg_match('/^[0-9]+$/', $dragonBranch) || (float) $dragonBranch > 2147483647)) {
                $errors[] = $this->t('Dragon sender branch ID must be a non-negative integer.');
            }
            if (!in_array($dragonCodType, array('cash', 'bankOrder', 'cheque', 'account'), true)) {
                $errors[] = $this->t('Invalid Dragon cash on delivery payment type.');
            }
        }
        if (!in_array($glsEnvironment, array('prod', 'demo'), true)) {
            $errors[] = $this->t('Invalid GLS environment.');
        }
        if ($glsEnabled === 1) {
            if ($glsPassword === '' || in_array('', $glsFields, true)) {
                $errors[] = $this->t('GLS API credentials, client number and pickup address fields are required.');
            }
            $clientNumber = $glsFields[\Bookurier::CONFIG_GLS_CLIENT_NUMBER];
            if (!preg_match('/^[1-9][0-9]*$/', $clientNumber) || (float) $clientNumber > 2147483647) {
                $errors[] = $this->t('A valid GLS client number is required.');
            }
        }

        if ($fanEnabled === 1) {
            if ($fanUser === '' || $fanPassword === '' || !preg_match('/^[1-9][0-9]*$/', $fanClientId)) {
                $errors[] = $this->t('FAN Courier API username, password and a valid client ID are required.');
            }
            foreach ($fanDimensions as $dimension) {
                if (!is_numeric($dimension) || !is_finite((float) $dimension) || (float) $dimension <= 0 || (float) $dimension > 999) {
                    $errors[] = $this->t('FAN Courier parcel dimensions must be between 0 and 999 cm, excluding zero.');
                    break;
                }
            }
        }
        if ($dpdEnabled === 1 && ($dpdUser === '' || $dpdPassword === '')) {
            $errors[] = $this->t('DPD API username and password are required when DPD is enabled.');
        }
        if ($apiUser === '') {
            $errors[] = $this->t('Bookurier API username is required.');
        }
        if ($apiPassword === '') {
            $errors[] = $this->t('Bookurier API password is required.');
        }
        if ($defaultPickupPoint <= 0) {
            $errors[] = $this->t('Bookurier default pickup point must be a positive integer.');
        }
        if (!$this->serviceOptionsProvider->isValid($defaultService)) {
            $errors[] = $this->t('Bookurier default service is invalid.');
        }
        if ($autoAwbEnabled === 1 && empty($autoAwbStatusIds)) {
            $errors[] = $this->t('At least one order status must be selected when Auto generate AWB is enabled.');
        }
        if (!empty($autoAwbStatusIds)) {
            $invalidStatusIds = array_diff($autoAwbStatusIds, $this->getAvailableOrderStatusIds());
            if (!empty($invalidStatusIds)) {
                $errors[] = $this->t('Auto AWB allowed statuses contain invalid values.');
            }
        }
        if ($samedayEnabled === 1) {
            if ($samedayUser === '') {
                $errors[] = $this->t('SameDay API username is required when SameDay is enabled.');
            }
            if ($samedayPassword === '') {
                $errors[] = $this->t('SameDay API password is required when SameDay is enabled.');
            }
        }
        if (!$this->isValidSamedayPackageType($samedayPackageType)) {
            $errors[] = $this->t('SameDay package type is invalid.');
        }

        if (empty($errors) && $samedayEnabled === 1) {
            try {
                $syncData = $this->pickupPointSyncService->syncAndStore($samedayUser, $samedayPassword, $samedayEnv, $samedayPickupPoint);
                $samedayPickupPoint = (int) $syncData['selected_id'];
            } catch (\Exception $e) {
                $errors[] = $this->t('SameDay pickup points could not be loaded: ') . $e->getMessage();
            }
        }

        if (!empty($errors)) {
            return $this->module->displayError(implode('<br>', $errors));
        }

        \Configuration::updateValue(\Bookurier::CONFIG_API_USER, $apiUser);
        \Configuration::updateValue(\Bookurier::CONFIG_API_KEY, $apiKey);
        \Configuration::updateValue(\Bookurier::CONFIG_DEFAULT_PICKUP_POINT, (string) $defaultPickupPoint);
        \Configuration::updateValue(\Bookurier::CONFIG_DEFAULT_SERVICE, (string) $defaultService);
        \Configuration::updateValue(\Bookurier::CONFIG_AUTO_AWB_ENABLED, (string) $autoAwbEnabled);
        \Configuration::updateValue(\Bookurier::CONFIG_AUTO_AWB_ALLOWED_STATUSES, implode(',', $autoAwbStatusIds));
        \Configuration::updateValue(\Bookurier::CONFIG_SAMEDAY_ENABLED, (string) $samedayEnabled);
        \Configuration::updateValue(\Bookurier::CONFIG_SAMEDAY_API_USERNAME, $samedayUser);
        \Configuration::updateValue(\Bookurier::CONFIG_SAMEDAY_ENV, $samedayEnv);
        \Configuration::updateValue(\Bookurier::CONFIG_SAMEDAY_PICKUP_POINT, (string) $samedayPickupPoint);
        \Configuration::updateValue(\Bookurier::CONFIG_SAMEDAY_PACKAGE_TYPE, (string) $samedayPackageType);
        \Configuration::updateValue(\Bookurier::CONFIG_SAMEDAY_SERVICES_CACHE, '{}');

        if ($apiPasswordInput !== '') {
            \Configuration::updateValue(\Bookurier::CONFIG_API_PASSWORD, $apiPasswordInput);
        }
        if ($samedayPasswordInput !== '') {
            \Configuration::updateValue(\Bookurier::CONFIG_SAMEDAY_API_PASSWORD, $samedayPasswordInput);
        }

        \Configuration::updateValue(\Bookurier::CONFIG_DPD_ENABLED, (string) $dpdEnabled);
        \Configuration::updateValue(\Bookurier::CONFIG_DPD_API_USERNAME, $dpdUser);
        if ($dpdPasswordInput !== '') {
            \Configuration::updateValue(\Bookurier::CONFIG_DPD_API_PASSWORD, $dpdPasswordInput);
        }

        \Configuration::updateValue(\Bookurier::CONFIG_FAN_ENABLED, (string) $fanEnabled);
        \Configuration::updateValue(\Bookurier::CONFIG_FAN_API_USERNAME, $fanUser);
        \Configuration::updateValue(\Bookurier::CONFIG_FAN_CLIENT_ID, $fanClientId);
        foreach ($fanDimensions as $key => $dimension) {
            \Configuration::updateValue($key, $dimension);
        }
        if ($fanPasswordInput !== '') {
            \Configuration::updateValue(\Bookurier::CONFIG_FAN_API_PASSWORD, $fanPasswordInput);
        }

        \Configuration::updateValue(\Bookurier::CONFIG_GLS_ENABLED, (string) $glsEnabled);
        \Configuration::updateValue(\Bookurier::CONFIG_GLS_ENV, $glsEnvironment);
        foreach ($glsFields as $key => $value) {
            \Configuration::updateValue($key, $value);
        }
        if ($glsPasswordInput !== '') {
            \Configuration::updateValue(\Bookurier::CONFIG_GLS_API_PASSWORD, $glsPasswordInput);
        }

        \Configuration::updateValue(\Bookurier::CONFIG_DRAGON_ENABLED, (string) $dragonEnabled);
        \Configuration::updateValue(\Bookurier::CONFIG_DRAGON_BRANCH_ID, $dragonBranch);
        \Configuration::updateValue(\Bookurier::CONFIG_DRAGON_COD_PAYMENT_TYPE, $dragonCodType);
        if ($dragonKeyInput !== '') {
            \Configuration::updateValue(\Bookurier::CONFIG_DRAGON_API_KEY, $dragonKeyInput);
        }

        $this->module->resetClients();

        return $this->module->displayConfirmation($this->t('Settings saved successfully.'));
    }

    private function normalizeSamedayEnvironment($environment)
    {
        return strtolower((string) $environment) === 'demo' ? 'demo' : 'prod';
    }

    private function isValidSamedayPackageType($packageType)
    {
        return in_array((int) $packageType, array(0, 1, 2), true);
    }

    private function resolveAutoAwbStatusIdsFromRequest()
    {
        $input = \Tools::getValue(\Bookurier::CONFIG_AUTO_AWB_ALLOWED_STATUSES, null);
        if ($input === null) {
            $input = \Tools::getValue(\Bookurier::CONFIG_AUTO_AWB_ALLOWED_STATUSES . '[]', array());
        }

        if (!is_array($input)) {
            $input = explode(',', (string) $input);
        }

        $statusIds = array();
        foreach ($input as $value) {
            $statusId = (int) $value;
            if ($statusId > 0) {
                $statusIds[] = $statusId;
            }
        }

        $statusIds = array_values(array_unique($statusIds));
        sort($statusIds);

        return $statusIds;
    }

    private function getAvailableOrderStatusIds()
    {
        $idLang = (int) (\Context::getContext()->language->id ?: \Configuration::get('PS_LANG_DEFAULT'));
        $states = \OrderState::getOrderStates($idLang);
        if (!is_array($states)) {
            return array();
        }

        $statusIds = array();
        foreach ($states as $state) {
            $idState = (int) ($state['id_order_state'] ?? 0);
            if ($idState > 0) {
                $statusIds[] = $idState;
            }
        }

        $statusIds = array_values(array_unique($statusIds));
        sort($statusIds);

        return $statusIds;
    }

    private function t($message)
    {
        return $this->module->l($message);
    }
}
