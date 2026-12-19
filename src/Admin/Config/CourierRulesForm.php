<?php

namespace Bookurier\Admin\Config;

use Bookurier\Routing\CourierRules;

class CourierRulesForm
{
    private $module;

    public function __construct($module)
    {
        $this->module = $module;
    }

    public function render()
    {
        if (\Shop::isFeatureActive() && \Shop::getContext() !== \Shop::CONTEXT_SHOP) {
            return $this->module->displayWarning($this->module->l('Select a shop to edit courier rules.'));
        }
        $service = new CourierRules();
        $rules = $service->getRules();
        $defaultCourier = $service->getDefaultCourier();
        $message = '';
        if (isset($_SERVER['REQUEST_METHOD']) && $_SERVER['REQUEST_METHOD'] === 'POST'
            && \Tools::isSubmit('submitBookurierRules')) {
            $context = \Context::getContext();
            if (!$this->isTokenValid()
                || !$context->employee || !$this->module->getPermission('configure')) {
                $message = $this->module->displayError($this->module->l('You do not have permission to change these settings.'));
            } else {
                try {
                    $input = \Tools::getValue('bookurier_rules', array());
                    $defaultCourier = $service->validateDefaultCourier(\Tools::getValue('bookurier_default_courier', 'bookurier'));
                    $rules = $service->validate($input);
                    if (!\Configuration::updateValue(CourierRules::CONFIG_KEY, json_encode($rules))
                        || !\Configuration::updateValue(CourierRules::DEFAULT_KEY, $defaultCourier)) {
                        throw new \RuntimeException('Could not save courier rules.');
                    }
                    $message = $this->module->displayConfirmation($this->module->l('Courier rules saved.'));
                } catch (\Exception $e) {
                    $message = $this->module->displayError(htmlspecialchars($this->module->l($e->getMessage()), ENT_QUOTES, 'UTF-8'));
                }
            }
        }
        \Context::getContext()->smarty->assign(array(
            'bookurier_rules' => $rules,
            'bookurier_default_courier' => $defaultCourier,
            'bookurier_counties' => $service->getCounties(),
            'bookurier_couriers' => CourierRules::availableCouriers(),
            'bookurier_rules_token' => \Tools::getAdminTokenLite('AdminModules'),
            'bookurier_rules_action' => \AdminController::$currentIndex . '&configure=' . $this->module->name,
        ));
        return $message . $this->module->display($this->module->getLocalPath() . 'bookurier.php', 'views/templates/admin/courier_rules.tpl');
    }

    private function isTokenValid()
    {
        // PS9 uses randomized CSRF tokens; validate the submitted value, not a newly generated token.
        if (class_exists('PrestaShopBundle\\Security\\Admin\\UserTokenManager')) {
            $container = \PrestaShop\PrestaShop\Adapter\SymfonyContainer::getInstance();
            $employee = \Context::getContext()->employee;
            return $container && $employee && $container->get('Symfony\\Component\\Security\\Csrf\\CsrfTokenManagerInterface')->isTokenValid(
                new \Symfony\Component\Security\Csrf\CsrfToken($employee->email, (string) \Tools::getValue('token'))
            );
        }

        return hash_equals(\Tools::getAdminTokenLite('AdminModules'), (string) \Tools::getValue('token'));
    }
}
