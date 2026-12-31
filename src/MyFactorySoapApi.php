<?php

namespace Supsign\LaravelMfSoap;

use Exception;
use stdClass;

class MyFactorySoapApi
{
	public $client = null;

    protected
        // $client = null,
        $cache = array(),
        $error = array('missing_parameter' => 'missing request parameter'),
        $product = null,
        $request = array(),
        $requiredFields	= array(
        	'ProductUpdate' => ['ProductID', 'ProductNumber', 'InActive', 'ProductType', 'Taxation', 'BaseDecimals', 'SalesQuantity', 'MainSupplier', 'ProductWeight'],
        	'ProductReactivate' => ['ProductID', 'ProductNumber', 'Name1', 'Name2', 'Matchcode', 'WeightUnit', 'ProductWeight', 'IsWebshopProduct', 'ManufacturerNumber', 'BaseUnit', 'SalesUnit', 'ProductType', 'Taxation', 'BaseDecimals', 'SalesQuantity', 'MainSupplier', 'ProductGroup']
        ),
        $response = null;

	public function __construct() 
	{
		$this->request['UserName'] = env('MF_SOAP_LOGIN');
		$this->request['Password'] = env('MF_SOAP_PASSWORD');
		$this->client = new \SoapClient(
			env('MF_SOAP_WSDL'),
			[
			    'trace' => true, 
			    'keep_alive' => false,
			    'connection_timeout' => 5000,
			    'cache_wsdl' => WSDL_CACHE_NONE,
			    'compression'   => SOAP_COMPRESSION_ACCEPT | SOAP_COMPRESSION_GZIP | SOAP_COMPRESSION_DEFLATE,
			]
		);

		return $this;
	}

	protected function clearRequestData() 
	{
		foreach (array_keys($this->request) AS $key) {
			if ($key == 'UserName' OR $key == 'Password') {
				continue;
			}

			unset($this->request[$key]);
		}

		return $this;
	}

	public function createSalesOrder(array $requestData = [])
	{
		$this->setRequestData(['Order' => $requestData]);

		return $this->client->CreateSalesOrder($this->request);
	}

	public function createPurchaseOrder(array $requestData)			//	keys: OrderTypeID, Supplier[SupplierID], ReferenceOrderNumber, PurchaseOrderPositions, ...
	{
		$this->setRequestData(['PurchaseOrder' => $requestData]);

		return $this->client->CreatePurchaseOrder($this->request);
	}

	public function getPurchaseOrdersByCondition(array $requestData)	//	keys: OrderID, OrderNumber, SupplierID, OrderDateFrom, OrderDateTo, OrderTypeID, ManualOrderStateID
	{
		$this->setRequestData(['PurchaseOrderCondition' => $requestData]);

		return $this->client->GetPurchaseOrdersByCondition($this->request);
	}

	public function processPurchaseOrder(int $orderId, array $requestData)	//	führt den Beleg $orderId weiter, etwa WE → RE; keys wie createPurchaseOrder, Positionen des Quellbelegs mit OrderPosID
	{
		$this->setRequestData(['OrderID' => $orderId, 'PurchaseOrder' => $requestData]);

		return $this->client->ProcessPurchaseOrder($this->request);
	}

	public function getBankDataS()										//	alle Bankverbindungen, auch die der Lieferanten: SupplierID, QRIBAN, InActive, ...
	{
		$this->setRequestData([]);

		return $this->client->GetBankDataS($this->request);
	}

	public function createProduct(array $requestData)					//	keys: Product[ProductID, ProductNumber, Name1, Name2, ...]
	{
		if (!isset($requestData['Product']['ProductNumber'])) {
			$requestData['Product']['ProductNumber'] = '*';
		}

		return $this->updateProduct($requestData, true);
	}

	public function getAddresses(array $requestData = []) 				// keys:	AddressID, AddressNumber, Name1, Name2, ....
	{				
		$this
			->setRequestData(['AddressCondition' => $requestData])
			->response = $this->client->GetAddresses($this->request);	//	gibts nicht, lol?

		return $this->response;
	}

	public function getCategories()
	{
		if (isset($this->cache['categories'])) {
			return $this->cache['categories'];
		}

		$this->response = $this->client->GetProductGroups($this->request);
		
		return $this->cache['categories'] = $this->response->GetProductGroupsResult->ProductGroups->ProductGroup;
	}

	public function getCountries()
	{
		$this->response = $this->client->GetCountries($this->request);

		return $this->response->GetCountriesResult->Countries->Country;
	}

	public function getCustomer(array $requestData = [])
	{
		$this->response = $this
			->setRequestData($requestData)
			->client->GetCustomer($this->request);

		return $this->response->GetCustomerResult->Customer;
	}

	public function getCustomers()
	{
		$this->response = $this->client->GetCustomers($this->request);

		return $this->response->GetCustomersResult->Customers->Customer;
	}

	public function getProductDimensions()
	{
		$this->response = $this->client->GetProductDimensions($this->request);

		return $this->response->GetProductDimensionsResult->Dimensions->Dimension;
	}

	public function getDiscountLists()
	{
		$this->response = $this->client->GetDiscountLists($this->request);

		return $this->response->GetDiscountListsResult->DiscountLists->DiscountList;
	}

	public function getHiringTimeTypes()								//	Zeittypen mit den erlaubten Aktivitäten und Entitäten
	{
		$this->setRequestData([]);

		return $this->client->GetHiringTimeTypes($this->request);
	}

	public function getProjectActivities()
	{
		$this->setRequestData([]);

		return $this->client->GetProjectActivities($this->request);
	}

	public function getHiringTimes(array $requestData)				//	keys: WorkingDateFrom, WorkingDateTo, ResourceID, EntityID, RecordID, TimeTypeID, ActivityID; 0 heisst alle
	{
		$this->setRequestData(['HiringTimeCondition' => $requestData]);

		return $this->client->GetHiringTimes($this->request);
	}

	/**
	 * Legt immer einen neuen Zeiteintrag an. IsCalculated heisst «schon verrechnet», nicht «Berechnen»:
	 * mit true liesse der nächste Lieferschein den Eintrag aus.
	 */
	public function putHiringTime(array $requestData)				//	keys: TimeTypeID, ActivityID, WorkingDate, StartTime, EndTime, Amount, ResourceID, EntityID (6100 Projekt, 7600 Supportfall), RecordID, EntryDesc
	{
		$this->setRequestData(['HiringTime' => ['EntryID' => 0, 'IsCalculated' => false] + $requestData]);

		return $this->client->PutHiringTime($this->request);
	}

	public function getMainSuppliers() 
	{
		$this->response = $this->client->GetMainSuppliers($this->request);

		return $this->response->GetMainSuppliersResult->Suppliers->Supplier;
	}

	public function getPaymentConditions()
	{
		$this->response = $this->client->GetPaymentConditions($this->request);

		return $this->response->GetPaymentConditionsResult->PaymentConditions->PaymentCondition;
	}

	public function getPriceLists()
	{
		$this->response = $this->client->GetPriceLists($this->request);

		return $this->response->GetPriceListsResult->PriceLists->PriceList;
	}

	public function getProduct(array $requestData): stdClass	// keys:	ProductID, ProductNumber
	{					
		$this->setRequestData($requestData);

		switch (true) {
			case array_key_exists('ProductID', $this->request):
				if (!empty($this->cache['Product'][$this->request['ProductID']])) {
					return $this->cache['Product'][$this->request['ProductID']];
				}

				$this->response = $this->client->GetProductByProductID($this->request);

				if (!isset($this->response->GetProductByProductIDResult->Product)) {
					throw new Exception('no Product Object was returned for '.$this->request['ProductID']);
				}

				return $this->cache['Product'][$this->request['ProductID']] = $this->response->GetProductByProductIDResult->Product;

			case array_key_exists('ProductNumber', $this->request):
				if (!empty($this->cache['Product'][$this->response->GetProductByProductNumberResult->Product->ProductID])) {
					return $this->cache['Product'][$this->response->GetProductByProductNumberResult->Product->ProductID];
				}

				$this->response = $this->client->GetProductByProductNumber($this->request);

				return $this->cache['Product'][$this->response->GetProductByProductNumberResult->Product->ProductID] = $this->response->GetProductByProductNumberResult->Product;

			default:
				throw new \Exception($this->error['missing_parameter'], 1);
		}
	}

	public function getProducts(array $requestData): array|object		// keys:	ChangeDate, Products[ProductID[], ProductNumber[]], GetDocuments
	{
		$this->setRequestData($requestData);

		$this->response = array_key_exists('GetDocuments', $this->request)
			? $this->client->GetProductsIndividual($this->request)
			: $this->client->GetProducts($this->request);

		return $this->getResponse()->GetProductsResult->Products->Product;
	}

	public function getProductStockInfos(array $requestData)
	{
		$this
			->setRequestData($requestData)
			->response = $this->client->GetProductStockInfos($this->request);

		return $this->response;
	}

	public function getProductStockValues(int $mfProductId): object
	{
		$this
			->setRequestData(['ProductID' => $mfProductId])
			->response = $this->client->GetProductStockValues($this->request);

		return $this->response;
	}

	public function getProductSupplierInformation(array $requestData)
	{	
		if (!isset($requestData['SupplierID']) OR !isset($requestData['Products'])) {
			throw new \Exception('missing request parameter', 1);
		}

		// if (isset($this->cache['productSupplierInformation'][$requestData['SupplierID']][$this->request['Products'][0]['ProductID']])) {
		// 	return $this->cache['productSupplierInformation'][$requestData['SupplierID']][$this->request['Products'][0]['ProductID']];
		// }

		$this->response = $this	//	= $this->cache['productSupplierInformation'][$requestData['SupplierID']][$this->request['Products'][0]['ProductID']] 
			->setRequestData($requestData)
			->client
				->GetProductSupplierInformations($this->request)->GetProductSupplierInformationsResult;

		if (!isset($this->response->ProductSupplierInformations->ProductSupplierInformation))
			return null;

		return $this->response->ProductSupplierInformations->ProductSupplierInformation;
	}

	public function getProductSuppliers(array $requestData) 
	{
		$this->setRequestData(['Product' => $requestData]);

    	if (!isset($this->request['Product']['ProductID']) AND !isset($this->request['Product']['ProductNumber'])) {
    		throw new \Exception($this->error['missing_parameter'], 1);
    	}

    	$this->response = $this
    		->setProductUpdateDefaultRequestData()
    		->client
    			->GetProductSuppliers($this->request);

    	return $this->response;
	}

    public function getResponse() 
    {
        return $this->response;
    }

    public function getSalesOrder(array $requestData) 
    {
    	if (!isset($requestData['OrderID'])) {
    		throw new \Exception($this->error['missing_parameter'], 1);
    	}

		$this
			->setRequestData($requestData)
			->response = $this->client->GetSalesOrder($this->request);

		return $this->response->GetSalesOrderResult->Order;
    }

    public function getSalesOrders(array $requestData) 
    {
    	if (!isset($requestData['OrderDate'])) {
    		throw new \Exception($this->error['missing_parameter'], 1);
    	}

		$this
			->setRequestData($requestData)
			->response = $this->client->GetSalesOrders($this->request);

		return $this->response->GetSalesOrdersResult->Orders->Order;
    }

    public function getSalesOrderPosition(array $requestData) 
    {
    	$salesOrder = $this->getSalesOrder(['OrderID' => $requestData['OrderID']]);

    	foreach ($salesOrder->OrderPositions AS $orderPosition) {
    		if ($orderPosition->OrderPosID == $requestData['OrderPositionID']) {
    			return $orderPosition;
    		}
    	}
 
 		throw new \Exception('position not found', 1);
    }

	public function getShippingConditions()
	{
		$this->response = $this->client->GetShippingConditions($this->request);

		return $this->response->GetShippingConditionsResult->ShipmentConditions->ShipmentCondition;
	}

	public function getSuppliers() 
	{
		$this->response = $this->client->GetSuppliers($this->request);

		return $this->response->GetSuppliersResult->Suppliers->Supplier;
	}

	public function getTaxFactorByKey($key) {
		return $this->getTaxRateByKey($key) / 100 + 1;
	}

	public function getTaxRateByKey($key)
	{
		foreach ($this->getTaxations() AS $taxation) {
			if ($taxation->TaxKey == $key) {
				return $taxation->TaxRate;
			}
		}

		throw new \Exception('taxRate not found', 1);
	}

	public function getTaxations()
	{
		if (isset($this->cache['taxation'])) {
			return $this->cache['taxation'];
		}

		$this->response = $this->client->GetTaxations($this->request);

		return $this->cache['taxation'] = $this->response->GetTaxationsResult->Taxations->Taxation;
	}

	protected function addRequestData(array $data)
	{
    	$this->request = array_merge($this->request, $data);

    	return $this;
	}

    protected function setRequestData(array $data)
    {
    	$this
    		->clearRequestData()
    		->request = array_merge($this->request, $data);

    	return $this;
    }

    protected function setProductUpdateDefaultRequestData() 
    {
    	if (!isset($this->request['Product']['ProductID']) AND !isset($this->request['Product']['ProductNumber'])) {
    		throw new \Exception($this->error['missing_parameter'], 1);
    	}

    	$tmpRequest = $this->request;

		$product = isset($this->request['Product']['ProductID']) 
			? $this->getProduct(['ProductID' => $this->request['Product']['ProductID']])
			: $this->getProduct(['ProductNumber' => $this->request['Product']['ProductNumber']]);

		$this->request = $tmpRequest;
		$this->product = $product;

    	foreach ($this->requiredFields['ProductUpdate'] AS $field) {
    		if (!isset($this->request['Product'][$field])) {
    			$this->request['Product'][$field] = $product->{$field};
    		}
    	}

    	return $this;
    }

    public function updateProduct(array $requestData, $put = false)			//	keys: Product[ProductID, ProductNumber, Name1, Name2, ...]
    {
    	$this->setRequestData(['Product' => $requestData]);

    	if (isset($requestData['ProductDescs'])) {
    		$this->addRequestData(['ProductDescs' => array($requestData['ProductDescs'])]);
    	}

    	if (isset($requestData['Attributes'])) {
    		$this->addRequestData(['Attributes' => array($requestData['Attributes'])]);
    	}

		if ($put) {
			$this->response = $this->client->PutProduct($this->request);

			return $this;
		}

		$this->setProductUpdateDefaultRequestData();

		if (array_key_exists('InActive', $requestData) AND !$requestData['InActive'] AND $this->product->InActive) {
			$this->reactivateProduct();
		}

		$this->response = $this->client->UpdateProduct($this->request);

		return $this;
    }

	/**
	 * UpdateProduct nimmt InActive=false mit ResponseCode OK an, lässt den Artikel in myfactory aber
	 * inaktiv (Stand 11/2026). Reaktivieren kann nur PutProduct, und ob das fehlende Felder leert, ist
	 * nicht dokumentiert: darum geht der bestehende Artikel so mit, wie createProduct ihn anlegt,
	 * Beschreibungen und Preise inklusive. Das eigentliche UpdateProduct folgt danach unverändert.
	 */
	protected function reactivateProduct()
	{
		$request = $this->request;
		$payload = ['InActive' => 0];

		foreach ($this->requiredFields['ProductReactivate'] AS $field) {
			$payload[$field] = $this->product->{$field};
		}

		foreach (['ProductDescs' => 'ProductDesc', 'ProductPrices' => 'PriceListPrice'] AS $field => $item) {
			if (isset($this->product->{$field}->{$item})) {
				$payload[$field] = is_array($this->product->{$field}->{$item}) ? $this->product->{$field}->{$item} : [$this->product->{$field}->{$item}];
			}
		}

		$result = $this->updateProduct($payload, true)->response->PutProductResult;
		$this->request = $request;

		if ($result->ResponseCode == 'ERROR') {
			throw new Exception('PutProduct '.$this->product->ProductNumber.': '.$result->ErrMsg, 1);
		}

		$this->product->InActive = false;

		return $this;
	}

    public function updateProductSupplierInformation(array $requestData)
    {
    	$this
    		->setRequestData(['ProductSupplierInformation' => $requestData])
			->response = $this->client->PutProductSupplierInformation($this->request);

		return $this;
    }
}