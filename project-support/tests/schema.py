"""Validate schema import and data invariants in a disposable MySQL Docker container.

Run from the project root: python3 project-support/tests/schema.py
Requires Docker and the mysql:8.0.40 image. No host ports or existing databases are used.
"""
from pathlib import Path
import re
import subprocess
import time
import uuid

ROOT = Path(__file__).resolve().parents[2]
container = 'delish-schema-check-' + uuid.uuid4().hex[:12]


def docker(*args, **kwargs):
    return subprocess.run(['docker', *args], check=True, capture_output=True, text=True, **kwargs)


def sql(statement, succeeds=True):
    result = subprocess.run(
        ['docker', 'exec', '-i', container, 'mysql', '-uroot', '-N', 'delish_schema_test'],
        input=statement, capture_output=True, text=True,
    )
    if succeeds and result.returncode:
        raise AssertionError(result.stderr)
    if not succeeds:
        assert result.returncode and ('ERROR 1062' in result.stderr or 'ERROR 3819' in result.stderr), result.stderr
    return result.stdout.strip()


try:
    docker('run', '--detach', '--rm', '--name', container, '--network', 'none',
           '--env', 'MYSQL_ALLOW_EMPTY_PASSWORD=yes', '--env', 'MYSQL_DATABASE=delish_schema_test',
           'mysql:8.0.40')
    for attempt in range(90):
        try:
            sql('SELECT 1;')
            break
        except AssertionError:
            if attempt == 89:
                raise
            time.sleep(1)
    schema = (ROOT / 'project-support/schema.sql').read_text()
    sql(schema)
    tables = set(sql('SHOW TABLES;').splitlines())
    referenced = set()
    for model in (ROOT / 'app/Models').glob('*.php'):
        referenced.update(re.findall(r'\bdelish_[a-z_]+\b', model.read_text()))
    for source in (ROOT / 'app').rglob('*.php'):
        referenced.update(re.findall(r'\b(?:FROM|JOIN|INTO|UPDATE)\s+(delish_[a-z_]+)', source.read_text(), re.I))
    assert referenced <= tables, referenced - tables
    assert len(tables) == 22, tables

    sql("""
    INSERT INTO delish_users(first_name,last_name,email,password_hash) VALUES ('Test','Customer','schema@example.test','test-only');
    INSERT INTO delish_categories(name) VALUES ('Test');
    INSERT INTO delish_products(category_id,name,storefront_details) VALUES (1,'Test honey','{}');
    INSERT INTO delish_product_variants(product_id,sku,size,price,stock_quantity) VALUES (1,'TEST','350g',25,10);
    INSERT INTO delish_delivery_zones(zone_name,zone_number,delivery_fee) VALUES ('Zone 1',1,10);
    INSERT INTO delish_delivery_locations(zone_id,name,estimate_days_max) VALUES (1,'Test location',3);
    INSERT INTO delish_customer_addresses(user_id,first_name,last_name,phone,region,city,street,is_default)
      VALUES (1,'Test','Customer','0200000000','Accra','Accra','Test street',1);
    INSERT INTO delish_carts(user_id,session_token_hash,expires_at) VALUES (1,REPEAT('a',64),DATE_ADD(UTC_TIMESTAMP(),INTERVAL 30 DAY));
    INSERT INTO delish_cart_items(cart_id,variant_id,quantity) VALUES (1,1,2);
    INSERT INTO delish_cart_quantity_lots(cart_id,variant_id,quantity,unit_price_when_added) VALUES (1,1,2,25);
    INSERT INTO delish_orders(user_id,order_reference,checkout_key_hash,guest_access_hash,customer_name,customer_email,
      customer_phone,fulfilment_method,subtotal,delivery_fee,total_amount,pickup_details)
      VALUES (1,'TEST-ORDER',REPEAT('b',64),REPEAT('c',64),'Test Customer','schema@example.test','0200000000','pickup',50,0,50,'Test pickup');
    INSERT INTO delish_order_items(order_id,variant_id,product_name,variant_size,quantity,unit_price,sku_snapshot)
      VALUES (1,1,'Test honey','350g',2,25,'TEST');
    INSERT INTO delish_order_cart_allocations(order_id,source_lot_id,cart_lot_id,quantity) VALUES (1,1,1,2);
    INSERT INTO delish_payments(order_id,transaction_reference,amount,initialization_state,initialization_started_at)
      VALUES (1,'TEST-PAYMENT',50,'in_progress',UTC_TIMESTAMP());
    INSERT INTO delish_inventory_reservations(payment_id,variant_id,quantity,expires_at)
      VALUES (1,1,2,DATE_ADD(UTC_TIMESTAMP(),INTERVAL 30 MINUTE));
    INSERT INTO delish_inventory_reservations(payment_id,variant_id,quantity,expires_at)
      VALUES (1,1,2,DATE_ADD(UTC_TIMESTAMP(),INTERVAL 30 MINUTE))
      ON DUPLICATE KEY UPDATE released_at=NULL;
    UPDATE delish_payments SET status='success',accepted_for_order=1,provider_amount=5000,
      provider_currency='GHS',verified_at=UTC_TIMESTAMP(),authorization_url='https://checkout.paystack.com/test',initialization_state='ready' WHERE id=1;
    UPDATE delish_orders SET status='paid',paid_at=UTC_TIMESTAMP(),inventory_deducted_at=UTC_TIMESTAMP(),cart_reconciled_at=UTC_TIMESTAMP() WHERE id=1;
    UPDATE delish_inventory_reservations SET released_at=UTC_TIMESTAMP() WHERE payment_id=1;
    INSERT INTO delish_inventory_movements(variant_id,order_id,kind,before_quantity,after_quantity,reason)
      VALUES (1,1,'sale',10,8,'Verified payment');
    INSERT INTO delish_reviews(order_item_id,rating,comment) VALUES (1,5,'Test');
    INSERT INTO delish_admin_audit_logs(actor_id,action,entity,entity_id,details) VALUES (1,'transition','order',1,'{"to":"paid"}');
    INSERT INTO delish_storefront_content(section,draft,published,published_at) VALUES ('business','{}','{}',UTC_TIMESTAMP());
    INSERT INTO delish_local_review_fixtures(variant_id,reviewer_name,review_date,rating) VALUES (1,'Preview',CURRENT_DATE(),5);
    UPDATE delish_users SET session_version=session_version+1 WHERE id=1;
    INSERT INTO delish_rate_limits(bucket_hash,attempt_count,expires_at) VALUES (REPEAT('e',64),0,DATE_ADD(UTC_TIMESTAMP(),INTERVAL 900 SECOND));
    UPDATE delish_rate_limits SET attempt_count=attempt_count+1 WHERE bucket_hash=REPEAT('e',64);
    INSERT INTO delish_orders(order_reference,checkout_key_hash,guest_access_hash,customer_name,customer_email,customer_phone,
      fulfilment_method,delivery_zone_id,delivery_address,delivery_zone_name,delivery_location_name,fulfilment_estimate,subtotal,delivery_fee,total_amount)
      VALUES ('DELIVERY',REPEAT('f',64),REPEAT('d',64),'Test','test@example.test','0200000000','delivery',1,'Test street','Zone 1','Test location','3 days',50,10,60);
    INSERT INTO delish_order_cart_allocations(order_id,source_lot_id,cart_lot_id,quantity) VALUES (2,1,1,2);
    """)
    assert sql('SELECT line_subtotal FROM delish_order_items WHERE id=1;') == '50.00'
    assert sql('SELECT COUNT(*) FROM delish_inventory_reservations;') == '1'
    sql("INSERT INTO delish_payments(order_id,transaction_reference,amount,status,accepted_for_order) VALUES (1,'DUPLICATE',50,'success',1);", False)
    sql("INSERT INTO delish_orders(order_reference,checkout_key_hash,guest_access_hash,customer_name,customer_email,customer_phone,fulfilment_method,subtotal,total_amount) VALUES ('DUPLICATE',REPEAT('b',64),REPEAT('d',64),'Test','test@example.test','0200000000','pickup',50,50);", False)
    sql('UPDATE delish_orders SET total_amount=1 WHERE id=1;', False)
    sql('UPDATE delish_cart_quantity_lots SET quantity=0 WHERE id=1;', False)
    sql('DELETE FROM delish_cart_quantity_lots WHERE id=1;')
    assert sql('SELECT source_lot_id,cart_lot_id IS NULL FROM delish_order_cart_allocations ORDER BY order_id;') == '1\t1\n1\t1'
    assert sql('SELECT attempt_count FROM delish_rate_limits;') == '1'
    print(f'PASS: imported {len(tables)} tables; all application SQL tables present; checkout, payment, stock and cart constraints verified.')
finally:
    subprocess.run(['docker', 'rm', '--force', '--volumes', container], capture_output=True)
