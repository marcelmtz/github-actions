<?php
// Rehearsal-only probe: why does a stored free-shipping coupon leave Flat Rate at $5?
use Magento\Framework\App\Bootstrap;
require '/var/www/html/app/bootstrap.php';
$om = Bootstrap::create(BP, $_SERVER)->getObjectManager();
$om->get(\Magento\Framework\App\State::class)->setAreaCode('frontend');

$coupon = $om->create(\Magento\SalesRule\Model\ResourceModel\Coupon\Collection::class)
    ->setOrder('coupon_id', 'DESC')->getFirstItem();
$rule = $om->create(\Magento\SalesRule\Model\Rule::class)->load($coupon->getRuleId());
echo "coupon={$coupon->getCode()} rule={$rule->getId()} simple_free_shipping=" . var_export($rule->getSimpleFreeShipping(), true) . "\n";
echo "FreeShippingInterface => " . get_class($om->get(\Magento\Quote\Model\Quote\Address\FreeShippingInterface::class)) . "\n";
echo "flatrate type=" . $om->get(\Magento\Framework\App\Config\ScopeConfigInterface::class)->getValue('carriers/flatrate/type', 'store') . "\n";

function probe($om, $sku, $code, $label) {
    $store = $om->get(\Magento\Store\Model\StoreManagerInterface::class)->getStore('default');
    $quote = $om->create(\Magento\Quote\Model\Quote::class);
    $quote->setStore($store)->setCustomerIsGuest(true)->setCustomerGroupId(0);
    $product = $om->create(\Magento\Catalog\Api\ProductRepositoryInterface::class)->get($sku, false, $store->getId(), true);
    $req = new \Magento\Framework\DataObject(['qty' => 1]);
    if ($product->getTypeId() === 'configurable') {
        $opts = [];
        foreach ($product->getTypeInstance()->getConfigurableAttributesAsArray($product) as $a) {
            $opts[$a['attribute_id']] = $a['values'][0]['value_index'];
        }
        $req->setData('super_attribute', $opts);
    }
    $r = $quote->addProduct($product, $req);
    if (is_string($r)) { echo "$label addProduct: $r\n"; return; }
    $addr = $quote->getShippingAddress();
    $addr->setCountryId('US')->setRegionId(57)->setPostcode('78701')->setCollectShippingRates(true)->setShippingMethod('flatrate_flatrate');
    $quote->setCouponCode($code);
    $quote->collectTotals();
    echo "$label " . json_encode([
        'type' => $product->getTypeId(),
        'coupon' => $quote->getCouponCode(),
        'applied_rule_ids' => $quote->getAppliedRuleIds(),
        'discount' => $addr->getDiscountAmount(),
        'address_free_shipping' => $addr->getFreeShipping(),
        'items' => array_map(fn($i) => [$i->getSku(), $i->getParentItem() ? 'child' : 'parent', $i->getFreeShipping()], $quote->getAllItems()),
        'rates' => array_map(fn($x) => [$x->getCode(), $x->getPrice()], $addr->getAllShippingRates()),
        'shipping_amount' => $addr->getShippingAmount(),
    ]) . "\n";
}

foreach ([2, 1] as $mode) {
    $rule->setSimpleFreeShipping($mode)->save();
    probe($om, 'Configurable Product 1', $coupon->getCode(), "mode=$mode configurable:");
    probe($om, 'product_dynamic_1', $coupon->getCode(), "mode=$mode simple:");
}
