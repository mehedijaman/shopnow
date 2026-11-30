<?php

use Devfaysal\BangladeshGeocode\Models\District;
use Devfaysal\BangladeshGeocode\Models\Division;
use Devfaysal\BangladeshGeocode\Models\Union;
use Devfaysal\BangladeshGeocode\Models\Upazila;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Modules\Customer\Models\Customer;
use Modules\Order\Enums\OrderStatus;
use Modules\Order\Enums\ShipmentStatus;
use Modules\Order\Enums\TransactionStatus;
use Modules\Order\Models\Order;
use Modules\Order\Models\OrderPayment;
use Modules\Order\Services\RecordOrderPayment;
use Modules\Product\Models\Product;
use Modules\Product\Models\ProductCategory;
use Modules\Support\Events\OrderPaymentConfirmed;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

beforeEach(function () {
    $category = ProductCategory::create([
        'name' => 'Test Category',
        'slug' => 'test-category',
    ]);

    $this->physicalProduct = Product::create([
        'category_id' => $category->id,
        'name' => 'Physical Product',
        'slug' => 'physical-product',
        'price' => 99.99,
        'quantity' => '10',
        'active' => true,
        'is_virtual' => false,
        'is_downloadable' => false,
    ]);

    $this->virtualProduct = Product::create([
        'category_id' => $category->id,
        'name' => 'Virtual Product',
        'slug' => 'virtual-product',
        'price' => 49.99,
        'quantity' => '10',
        'active' => true,
        'is_virtual' => true,
        'is_downloadable' => true,
    ]);
});

test('order can be placed via site', function () {
    $response = $this->post('/site-order-store', [
        'name' => 'John Doe',
        'phone' => '01712345678',
        'items' => [
            [
                'item' => ['id' => $this->physicalProduct->id, 'price' => 99.99],
                'quantity' => 2,
            ],
        ],
    ]);

    $response->assertStatus(201);

    $response->assertJson([
        'message' => 'Order placed successfully.',
        'order_id' => $response->json('order_id'),
    ]);

    $this->assertDatabaseHas('orders', [
        'name' => 'John Doe',
        'phone' => '01712345678',
    ]);
});

test('checkout note is saved as order notes and shown on confirmation', function () {
    $response = $this->post('/site-order-store', [
        'name' => 'Note Customer',
        'phone' => '01712345678',
        'note' => 'Please call before delivery.',
        'items' => [
            [
                'item' => ['id' => $this->physicalProduct->id, 'price' => 99.99],
                'quantity' => 1,
            ],
        ],
    ]);

    $response->assertStatus(201);

    $order = Order::where('name', 'Note Customer')->first();

    expect($order)->not->toBeNull();
    expect($order->notes)->toBe('Please call before delivery.');

    $this->get('/order-confirm/'.$order->id)
        ->assertStatus(200)
        ->assertSee('Please call before delivery.');
});

test('order confirmation page loads', function () {
    $order = Order::create([
        'name' => 'John Doe',
        'phone' => '01712345678',
    ]);

    $response = $this->get('/order-confirm/'.$order->id);

    $response->assertStatus(200);
});

test('virtual-only order sets requires_shipping false and creates no shipment', function () {
    $response = $this->post('/site-order-store', [
        'name' => 'Jane Doe',
        'phone' => '01812345678',
        'items' => [
            [
                'item' => ['id' => $this->virtualProduct->id, 'price' => 49.99],
                'quantity' => 1,
            ],
        ],
    ]);

    $response->assertStatus(201);

    $order = Order::where('name', 'Jane Doe')->first();

    expect($order)->not->toBeNull();
    expect($order->requires_shipping)->toBe(0);
    expect($order->orderShipments()->count())->toBe(0);
});

test('mixed cart sets requires_shipping true and creates shipment', function () {
    $response = $this->post('/site-order-store', [
        'name' => 'Jack Doe',
        'phone' => '01912345678',
        'items' => [
            [
                'item' => ['id' => $this->virtualProduct->id, 'price' => 49.99],
                'quantity' => 1,
            ],
            [
                'item' => ['id' => $this->physicalProduct->id, 'price' => 99.99],
                'quantity' => 2,
            ],
        ],
    ]);

    $response->assertStatus(201);

    $order = Order::where('name', 'Jack Doe')->first();

    expect($order)->not->toBeNull();
    expect($order->requires_shipping)->toBe(1);
    expect($order->orderShipments()->count())->toBe(1);
    expect($order->orderShipments()->first()->shopment_status)->toBe(ShipmentStatus::Pending);
});

test('physical-only order sets requires_shipping true and creates shipment', function () {
    $response = $this->post('/site-order-store', [
        'name' => 'Jill Doe',
        'phone' => '01912345679',
        'items' => [
            [
                'item' => ['id' => $this->physicalProduct->id, 'price' => 99.99],
                'quantity' => 1,
            ],
        ],
    ]);

    $response->assertStatus(201);

    $order = Order::where('name', 'Jill Doe')->first();

    expect($order)->not->toBeNull();
    expect($order->requires_shipping)->toBe(1);
    expect($order->orderShipments()->count())->toBe(1);
});

test('RecordOrderPayment creates OrderPayment row and fires event on success', function () {
    Event::fake();

    $order = Order::create([
        'name' => 'Payment Test',
        'phone' => '01700000000',
        'total' => 99.99,
        'requires_shipping' => false,
    ]);

    $order->orderProducts()->create([
        'product_id' => $this->virtualProduct->id,
        'quantity' => 1,
        'unit_price' => 49.99,
        'discount' => 0,
        'total_price' => 49.99,
    ]);

    $service = app(RecordOrderPayment::class);
    $payment = $service->run($order, [
        'payment_status' => 'success',
        'payment_method' => 'cod',
        'amount_paid' => 99.99,
    ]);

    expect($payment)->toBeInstanceOf(OrderPayment::class);
    expect($payment->payment_status)->toBe(TransactionStatus::Success);
    expect((float) $payment->amount_paid)->toBe(99.99);

    $this->assertDatabaseHas('order_payments', [
        'order_id' => $order->id,
        'payment_status' => 'success',
        'payment_method' => 'cod',
    ]);

    Event::assertDispatched(OrderPaymentConfirmed::class, function ($event) use ($order) {
        return $event->orderId === $order->id
            && count($event->items) === 1
            && $event->items[0]['is_downloadable'] === true;
    });
});

test('RecordOrderPayment does not fire event on failed payment', function () {
    Event::fake();

    $order = Order::create([
        'name' => 'Fail Test',
        'phone' => '01700000001',
        'total' => 49.99,
        'requires_shipping' => true,
    ]);

    $service = app(RecordOrderPayment::class);
    $payment = $service->run($order, [
        'payment_status' => 'failed',
        'payment_method' => 'cod',
    ]);

    expect($payment->payment_status)->toBe(TransactionStatus::Failed);

    Event::assertNotDispatched(OrderPaymentConfirmed::class);
});

test('RecordOrderPayment auto-completes order when requires_shipping is false', function () {
    $order = Order::create([
        'name' => 'Auto Complete',
        'phone' => '01700000002',
        'total' => 49.99,
        'status' => 'pending',
        'requires_shipping' => false,
    ]);

    $service = app(RecordOrderPayment::class);
    $service->run($order, [
        'payment_status' => 'success',
        'payment_method' => 'cod',
    ]);

    $order->refresh();

    expect($order->status)->toBe(OrderStatus::Completed);
});

test('RecordOrderPayment does not auto-complete order when requires_shipping is true', function () {
    $order = Order::create([
        'name' => 'No Auto Complete',
        'phone' => '01700000003',
        'total' => 99.99,
        'status' => 'pending',
        'requires_shipping' => true,
    ]);

    $service = app(RecordOrderPayment::class);
    $service->run($order, [
        'payment_status' => 'success',
        'payment_method' => 'cod',
    ]);

    $order->refresh();

    expect($order->status)->toBe(OrderStatus::Pending);
});

test('OrderPaymentConfirmed event payload has correct structure', function () {
    $customer = Customer::factory()->create();

    $order = Order::create([
        'name' => 'Event Payload',
        'phone' => '01700000004',
        'customer_id' => $customer->id,
        'email' => 'test@example.com',
        'total' => 49.99,
    ]);

    $order->orderProducts()->create([
        'product_id' => $this->virtualProduct->id,
        'quantity' => 2,
        'unit_price' => 24.995,
        'discount' => 0,
        'total_price' => 49.99,
    ]);

    Event::fake();

    $service = app(RecordOrderPayment::class);
    $service->run($order, [
        'payment_status' => 'success',
        'payment_method' => 'cod',
    ]);

    Event::assertDispatched(OrderPaymentConfirmed::class, function (OrderPaymentConfirmed $event) use ($order, $customer) {
        expect($event->orderId)->toBe($order->id);
        expect($event->customerId)->toBe($customer->id);
        expect($event->customerEmail)->toBe('test@example.com');
        expect($event->items)->toBeArray();
        expect($event->items[0])->toHaveKeys(['product_id', 'order_product_id', 'quantity', 'is_downloadable']);
        expect($event->items[0]['is_downloadable'])->toBeTrue();

        return true;
    });
});

test('order placed by authenticated customer sets customer_id', function () {
    $customer = Customer::factory()->create();

    $response = $this->actingAs($customer, 'customer')->post('/site-order-store', [
        'name' => 'Authenticated customer',
        'phone' => '01712345678',
        'items' => [
            [
                'item' => ['id' => $this->physicalProduct->id, 'price' => 99.99],
                'quantity' => 1,
            ],
        ],
    ]);

    $response->assertStatus(201);

    $this->assertDatabaseHas('orders', [
        'name' => 'Authenticated customer',
        'customer_id' => $customer->id,
    ]);
});

test('orders page is guest protected', function () {
    $response = $this->get('/account/orders');
    $response->assertRedirect(route('customerAuth.loginForm'));
});

test('orders page can be rendered for authenticated customer', function () {
    $customer = Customer::factory()->create();

    $order = Order::create([
        'name' => 'Customer Order',
        'phone' => '01712345678',
        'customer_id' => $customer->id,
    ]);

    $response = $this->actingAs($customer, 'customer')->get('/account/orders');

    $response->assertStatus(200);
    $response->assertSee('#'.$order->id);
});

test('order store saves customer address on the fly if customer has no addresses', function () {
    $customer = Customer::factory()->create();

    // Verify customer has no addresses initially
    expect($customer->addresses()->count())->toBe(0);

    // Create geocode dummy entries
    $division = Division::create([
        'id' => 1,
        'name' => 'Dhaka',
        'bn_name' => 'ঢাকা',
        'url' => 'www.dhakadiv.gov.bd',
    ]);

    $district = District::create([
        'id' => 1,
        'division_id' => 1,
        'name' => 'Dhaka',
        'bn_name' => 'ঢাকা',
        'lat' => '23.7115253',
        'lon' => '90.4111451',
        'url' => 'www.dhakadis.gov.bd',
    ]);

    $upazila = Upazila::create([
        'id' => 1,
        'district_id' => 1,
        'name' => 'Dhamrai',
        'bn_name' => 'ধামরাই',
        'url' => 'dhamrai.dhaka.gov.bd',
    ]);

    $union = Union::create([
        'id' => 1,
        'upazila_id' => 1,
        'name' => 'Gangutia',
        'bn_name' => 'গাঙ্গুটিয়া',
        'url' => 'gangutiaup.dhaka.gov.bd',
    ]);

    $response = $this->actingAs($customer, 'customer')->post('/site-order-store', [
        'name' => 'Authenticated customer',
        'phone' => '01712345678',
        'division' => 'Dhaka',
        'district' => 'Dhaka',
        'upazila' => 'Dhamrai',
        'union' => 'Gangutia',
        'division_id' => 1,
        'district_id' => 1,
        'upazila_id' => 1,
        'union_id' => 1,
        'address' => 'House 123, Road 4',
        'items' => [
            [
                'item' => ['id' => $this->physicalProduct->id, 'price' => 99.99],
                'quantity' => 1,
            ],
        ],
    ]);

    $response->assertStatus(201);

    // Verify address was created on the fly and is set as default
    $customer->refresh();
    expect($customer->addresses()->count())->toBe(1);

    $address = $customer->addresses()->first();
    expect($address->address)->toBe('House 123, Road 4');
    expect($address->name)->toBe('Authenticated customer');
    expect($address->phone)->toBe('01712345678');
    expect($address->district_id)->toBe(1);
    expect($address->upazilla_id)->toBe(1);
    expect($address->union_id)->toBe(1);
    expect($address->default)->toBeTrue();
});

test('order store saves new customer address on the fly even if customer already has addresses when selected_address_id is new', function () {
    $customer = Customer::factory()->create();

    // Create an existing address for the customer
    $customer->addresses()->create([
        'address' => 'Old Address 123',
        'default' => true,
    ]);

    expect($customer->addresses()->count())->toBe(1);

    // Create geocode dummy entries
    $division = Division::create([
        'id' => 2,
        'name' => 'Chittagong',
        'bn_name' => 'চট্টগ্রাম',
        'url' => 'www.chittagongdiv.gov.bd',
    ]);

    $district = District::create([
        'id' => 2,
        'division_id' => 2,
        'name' => 'Chittagong',
        'bn_name' => 'চট্টগ্রাম',
        'lat' => '22.335',
        'lon' => '91.831',
        'url' => 'www.chittagongdis.gov.bd',
    ]);

    $response = $this->actingAs($customer, 'customer')->post('/site-order-store', [
        'name' => 'Recipient Name',
        'phone' => '01812345678',
        'division' => 'Chittagong',
        'district' => 'Chittagong',
        'division_id' => 2,
        'district_id' => 2,
        'selected_address_id' => 'new',
        'address' => 'New Address 456',
        'items' => [
            [
                'item' => ['id' => $this->physicalProduct->id, 'price' => 99.99],
                'quantity' => 1,
            ],
        ],
    ]);

    $response->assertStatus(201);

    // Verify address was created on the fly and is NOT set as default since they already had a default one
    $customer->refresh();
    expect($customer->addresses()->count())->toBe(2);

    $newAddress = $customer->addresses()->orderBy('id', 'desc')->first();
    expect($newAddress->address)->toBe('New Address 456');
    expect($newAddress->name)->toBe('Recipient Name');
    expect($newAddress->phone)->toBe('01812345678');
    expect($newAddress->district_id)->toBe(2);
    expect($newAddress->default)->toBeFalse();
});

test('order can be placed using existing address', function () {
    $customer = Customer::factory()->create();

    $address = $customer->addresses()->create([
        'address' => 'My Saved Address',
        'division_id' => 1,
        'district_id' => 1,
        'upazilla_id' => 1,
        'union_id' => 1,
        'country' => 'Bangladesh',
        'default' => true,
    ]);

    $response = $this->actingAs($customer, 'customer')->post('/site-order-store', [
        'name' => 'Authenticated Customer',
        'phone' => '01712345678',
        'division' => 'Dhaka',
        'district' => 'Dhaka',
        'upazila' => 'Dhamrai',
        'union' => 'Gangutia',
        'division_id' => null,
        'district_id' => null,
        'upazila_id' => null,
        'union_id' => null,
        'address' => 'My Saved Address',
        'selected_address_id' => $address->id,
        'items' => [
            [
                'item' => ['id' => $this->physicalProduct->id, 'price' => 99.99],
                'quantity' => 1,
            ],
        ],
    ]);

    $response->assertStatus(201);
});
