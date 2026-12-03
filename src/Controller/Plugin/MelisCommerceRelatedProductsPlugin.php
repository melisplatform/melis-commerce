<?php

/**
 * Melis Technology (http://www.melistechnology.com)
 *
 * @copyright Copyright (c) 2016 Melis Technology (http://www.melistechnology.com)
 *
 */

namespace MelisCommerce\Controller\Plugin;

use MelisEngine\Controller\Plugin\MelisTemplatingPlugin;
use MelisFront\Navigation\MelisFrontNavigation;
use Laminas\Session\Container;
use Laminas\View\Model\ViewModel;

/**
 * This plugin implements the business logic of the
 * "show related product plugin" plugin.
 * 
 * Please look inside app.plugins.products.php for possible awaited parameters
 * in front and back function calls.
 * 
 * front() and back() are the only functions to create / update.
 * front() generates the website view
 * back() generates the plugin view in template edition mode (TODO)
 * 
 * Configuration can be found in $pluginConfig / $pluginFrontConfig / $pluginBackConfig
 * Configuration is automatically merged with the parameters provided when calling the plugin.
 * Merge detects automatically from the route if rendering must be done for front or back.
 * 
 * How to call this plugin without parameters:
 * $plugin = $this->MelisCommerceRelatedProductsPlugin();
 * $pluginView = $plugin->render();
 *
 * How to call this plugin with custom parameters:
 * $plugin = $this->MelisCommerceRelatedProductsPlugin();
 * $parameters = array(
 *      'template_path' => 'MelisDemo/your-custom-template'
 * );
 * $pluginView = $plugin->render($parameters);
 * 
 * How to add to your controller's view:
 * $view->addChild($pluginView, 'relatedProducts');
 * 
 * How to display in your controller's view:
 * echo $this->relatedProducts;
 * 
 * 
 */
class MelisCommerceRelatedProductsPlugin extends MelisTemplatingPlugin
{
    use MelisCommercePluginWidthTrait;
    use MelisCommercePluginRouteTrait;
    public function __construct($updatesPluginConfig = array())
    {
        $this->configPluginKey = 'meliscommerce';
        $this->pluginXmlDbKey = 'MelisCommerceRelatedProductsPlugin';
        parent::__construct($updatesPluginConfig);
    }

    
    /**
     * This function gets the data's and create an array of variables
     * that will be associated with the child view generated.
     */
    public function front()
    {

        $container = new Container('melisplugins');
        $langId = $container['melis-plugins-lang-id'];

        $data = $this->getFormData();
        // the product of the URL (/pid/N) first, then the one configured in the plugin (Mantis #0011156)
        $productId = $this->commerceRouteParam('productId') ?: (($data['m_product_id']) ? $data['m_product_id'] : null);
        $productSvc = $this->getServiceManager()->get('MelisComProductService');
        $assocProducts = $productSvc->getAssocProducts($productId, $langId);
        $data = array();

        // Same price as ProductList / the cart (Mantis #0011160): getProductVariantPriceById returned the
        // cheapest price row of any variant, any country, any client group.
        $ecomAuthSrv = $this->getServiceManager()->get('MelisComAuthenticationService');
        $clientGroupId = $ecomAuthSrv->hasIdentity() ? $ecomAuthSrv->getClientGroup() : 1;

        foreach($assocProducts as $productObj){

            // display price = product price, else the lowest valid variant price (country general, client group)
            $basic = $productSvc->getProductBasicDetails($productObj->getId(), null, $clientGroupId, $langId);
            $productObj->display_price = $basic['prd_price_details'] ?? [];
            $data[]= $productObj;
        }

        // Page of the links when the item's SEO sets none (Mantis #0011156): the plugin's page link, else the
        // product page the plugin is on (it shows the product of the URL or of its ProductShow plugin). Without
        // a page link the links fell back to page 1, the home page (Mantis #0011596).
        $productPageId = $this->commerceTargetPageId((string) ($this->pluginFrontConfig['m_product_page_link'] ?? ''));
        if (!$productPageId && ($this->commerceRouteParam('productId') || $this->productShownOnPage())) {
            $productPageId = (int) ($this->pluginFrontConfig['pageId'] ?? 0) ?: null;
        }

        // Create an array with the variables that will be available in the view
        $viewVariables = array(
            'relatedProducts' => $data,
            'isInFront' => $this->isInFront(),
            'langId' => $langId,
            'productPageId' => $productPageId,
        );
        
        // return the variable array and let the view be created
        return $viewVariables;
    }

    /**
     * @return bool
     */
    private function isInFront()
    {
        if($this->renderMode == 'front'){
            return true;
        }else{
            return false;
        }
    }

    /**
     * This function generates the form displayed when editing the parameters of the plugin
     */
    public function createOptionsForms()
    {
        // construct form
        $factory = new \Laminas\Form\Factory();
        $formElements = $this->getServiceManager()->get('FormElementManager');
        $factory->setFormElementManager($formElements);
        $formConfig = $this->pluginBackConfig['modal_form'];

        $response = [];
        $render   = [];
        if (!empty($formConfig))
        {
            $request = $this->getServiceManager()->get('request');
            $parameters = $request->getQuery()->toArray();
            if (!isset($parameters['validate'])){
                $formData = $this->getFormData();
            }

            foreach ($formConfig as $formKey => $config)
            {
                $form = $factory->createForm($config);

                if (!isset($parameters['validate']))
                {
                    $form->setData($formData);
                    $viewModelTab = new ViewModel();
                    $viewModelTab->setTemplate($config['tab_form_layout']);
                    $viewModelTab->modalForm = $form;
                    $viewModelTab->formData   = $formData;

                    $viewRender = $this->getServiceManager()->get('ViewRenderer');
                    $html = $viewRender->render($viewModelTab);
                    array_push($render, array(
                        'name' => $config['tab_title'],
                        'icon' => $config['tab_icon'],
                        'html' => $html
                    ));
                }
                else
                {
                    // validate the forms and send back an array with errors by tabs
                    $success = false;
                    $errors = array();

                    $post = $request->getPost()->toArray();

                    $form->setData($post);

                    if ($form->isValid())
                    {
                        $success = true;
                    }
                    else
                    {
                        $errors = $form->getMessages();

                        foreach ($errors as $keyError => $valueError)
                        {
                            foreach ($config['elements'] as $keyForm => $valueForm)
                            {
                                if ($valueForm['spec']['name'] == $keyError && !empty($valueForm['spec']['options']['label']))
                                {
                                    $errors[$keyError]['label'] = $valueForm['spec']['options']['label'];
                                }
                            }
                        }
                    }

                    array_push($response, array(
                        'name' => $this->pluginBackConfig['modal_form'][$formKey]['tab_title'],
                        'success' => $success,
                        'errors' => $errors,
                        'message' => '',
                    ));
                }
            }
        }

        if (!isset($parameters['validate']))
        {
            return $render;
        }
        else
        {
            return $response;
        }
    }

    /**
     * Returns the data to populate the form inside the modals when invoked
     * @return array|bool|null
     */
    public function getFormData()
    {
        return $this->pluginFrontConfig;
    }

    /**
     * This method will decode the XML in DB to make it in the form of the plugin config file
     * so it can override it. Only front key is needed to update.
     * The part of the XML corresponding to this plugin can be found in $this->pluginXmlDbValue
     */
    public function loadDbXmlToPluginConfig()
    {
        $configValues = array();

        $xml = simplexml_load_string($this->pluginXmlDbValue);

        if ($xml)
        {
            if (!empty($xml->template_path))
            {
                $configValues['template_path'] = (string)$xml->template_path;
            }

            if (!empty($xml->m_product_id))
            {
                $configValues['m_product_id'] = (string)$xml->m_product_id;
            }
        }

        $configValues = array_merge($configValues, $this->commercePageLinkFromXml($xml ?? null, 'm_product_page_link'));
        return $configValues;
    }

    /**
     * This method saves the XML version of this plugin in DB, for this pageId
     * Automatically called from savePageSession listenner in PageEdition
     */
    public function savePluginConfigToXml($parameters)
    {
        $xmlValueFormatted = '';

        // template_path is mendatory for all plugins
        if (!empty($parameters['template_path']))
        {
            $xmlValueFormatted .= "\t\t" . '<template_path><![CDATA[' . $parameters['template_path'] . ']]></template_path>';
        }

        if (!empty($parameters['m_product_id']))
        {
            $xmlValueFormatted .= "\t\t" . '<m_product_id><![CDATA[' . $parameters['m_product_id'] . ']]></m_product_id>';
        }

        $xmlValueFormatted .= $this->commercePageLinkToXml($parameters, 'm_product_page_link');

        // Something has been saved, let's generate an XML for DB
        //if (!empty($xmlValueFormatted))
        //{
            $xmlValueFormatted = "\t".'<'.$this->pluginXmlDbKey.' id="'.preg_replace('/[^A-Za-z0-9_-]/', '', (string) ($parameters['melisPluginId'] ?? '')).'">'.$xmlValueFormatted."\t".'</'.$this->pluginXmlDbKey.'>'."\n";
        //}

        return $xmlValueFormatted;
    }
}
