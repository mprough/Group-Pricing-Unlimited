"""Run only inside a disposable, loopback-only GitHub Actions test store."""
import os, re, email, shutil
from email import policy
from pathlib import Path
import pymysql
from playwright.sync_api import sync_playwright
assert os.getenv('GITHUB_ACTIONS')=='true'
db=pymysql.connect(host='127.0.0.1',user='gpu_fixture',password=os.environ['GPU_DB_PASSWORD'],database='gpu_ci',autocommit=True)
def sql(query,args=()):
    with db.cursor() as cur:
        cur.execute(query,args)
        return cur.fetchall()
def config(k,v):
    sql('UPDATE configuration SET configuration_value=%s WHERE configuration_key=%s',(v,k))
def go(page):
    p.goto('http://127.0.0.1:8098/index.php?main_page='+page,wait_until='domcontentloaded')
    ready()
def ready():
    if 'main_page=checkout_one' not in p.url:
        p.wait_for_load_state('load')
        return
    p.wait_for_load_state('networkidle',timeout=10000)
def submit(name):
    f=p.locator('form[name="'+name+'"]').first
    f.locator('input[type=image]:visible,input[type=submit]:visible,button[type=submit]:visible,button:not([type]):visible').last.click()
    ready()
def field(selector,value):
    a=p.locator(selector+':visible')
    if a.count(): a.first.fill(value)
def tick(selector):
    for a in p.locator(selector+':visible').all():
        if not a.is_checked():a.check()
def guest(address):
    submit('guest')
    field('input[name=email_address]',address)
    field('input[name=email_address_conf]',address)
    field('input[name=telephone]','4045550123')
    if p.locator('#opc-guest-save:visible').count():
        p.locator('#opc-guest-save').click()
        ready()
    for k,v in dict(firstname='Test',lastname='Buyer',street_address='123 Sample Street',city='Atlanta',postcode='30303',state='Georgia',telephone='4045550123').items():
        field('input[name="'+k+'[bill]"]',v)
    field('input[name=telephone]','4045550123')
    zone=p.locator('select[name="zone_id[bill]"]:visible')
    if zone.count():zone.select_option('19')
    p.locator('#opc-bill-save').click()
    ready()
title="Remise d'équipe"
def checkmail(before,address,total,oid,deduction):
    messages=[]
    for file in set(Path('../mail').glob('*.eml'))-before:
        m=email.message_from_bytes(file.read_bytes(),policy=policy.default)
        if address in str(m['To']):
            messages.append(m)
    assert len(messages)==1,('recipient count',len(messages),address)
    m=messages[0]
    parts=[part for part in m.walk() if part.get_content_type() in ['text/plain','text/html']]
    assert 'text/plain' in [part.get_content_type() for part in parts]
    if address.startswith('member'): assert 'text/html' in [part.get_content_type() for part in parts]
    for part in parts:
        txt=part.get_content()
        assert (title in txt)==bool(deduction) and 'd&#039;équipe' not in txt, (part.get_content_type(),[x[:160] for x in txt.splitlines() if 'Remise' in x])
        assert total in txt and str(oid) in txt,(part.get_content_type(),txt[:400])
    return ','.join(a.get_content_type() for a in parts)
def run(template,opc,who,mode,qty):
    sql("UPDATE plugin_control SET status=%s WHERE unique_key='GroupPricingUnlimited'",(2 if mode=='Off' else 1,))
    config('MODULE_ORDER_TOTAL_INSTALLED','ot_subtotal.php;ot_shipping.php;'+('' if mode=='Off' else 'ot_gpu.php;')+'ot_tax.php;ot_total.php')
    config('MODULE_ORDER_TOTAL_GPU_ATTRIBUTES','Apply group pricing to base price')
    sql('DELETE FROM products_attributes WHERE products_id=2')
    sql('DELETE FROM products_discount_quantity WHERE products_id=2')
    sql("UPDATE products SET products_priced_by_attribute=%s,products_discount_type=%s,products_discount_type_from=0 WHERE products_id=2",(int(bool(qty)),int(bool(qty))))
    if qty:
        sql("INSERT INTO products_attributes(products_id,options_id,options_values_id,options_values_price,price_prefix,attributes_default,attributes_discounted,attributes_price_base_included) VALUES(2,4,2,40,'+',1,1,0)")
        sql("INSERT INTO products_discount_quantity(discount_id,products_id,discount_qty,discount_price) VALUES(1,2,3,10)")
    units=qty or 1
    print('START',template,opc,who,mode)
    sql('UPDATE template_select SET template_dir=%s',(template,))
    config('SESSION_BLOCK_SPIDERS','False')
    config('CHECKOUT_ONE_ENABLED','true' if opc else 'false')
    config('MODULE_ORDER_TOTAL_GPU_STATUS',mode)
    prev=sql('select coalesce(max(orders_id),0) from orders')[0][0]
    before=set(Path('../mail').glob('*.eml'))
    address=who+'@example.com'
    member=who=='member' and mode!='Off'
    native=126 if qty==3 else 100
    net=(107 if qty==3 else 100 if qty else 71) if member else native
    gross=net if mode=='Product' else native
    expected=net*units+5
    total='$%.2f'%expected
    if who!='guest':
        go('login')
        p.locator('form[name=loginForm] input[name=email_address]').fill(address)
        p.locator('form[name=loginForm] input[name=password]').fill('Sample-Test-739!')
        submit('loginForm')
    go('product_info&products_id=2')
    assert '/templates/'+template+'/' in p.content(),template
    if qty:
        if mode=='Product':
            assert '$100.00' in p.locator('body').inner_text()
        p.locator('form[name=cart_quantity] input[name=cart_quantity]').fill(str(qty))
    submit('cart_quantity')
    go('shopping_cart')
    assert ('$%.2f'%(gross*units)) in p.locator('body').inner_text()
    if who=='guest':
        go('login')
        guest(address)
    else:
        go('checkout_one' if opc else 'checkout_shipping')
    if opc:
        assert 'main_page=checkout_one' in p.url
        tick('input[name=payment][value=moneyorder]')
        ready()
        tick('input[name=conditions]')
        p.locator('#opc-order-review:visible,#opc-order-confirm:visible').first.click()
        ready()
    else:
        assert 'main_page=checkout_shipping' in p.url
        submit('checkout_address')
        tick('input[name=payment][value=moneyorder]')
        tick('input[name=conditions]')
        print('Payment button',p.locator('form[name=checkout_payment] [onclick*="submitFunction"]').evaluate_all('els=>els.map(e=>e.getAttribute("onclick"))'))
        submit('checkout_payment')
    assert ('checkout_one_confirmation' if opc else 'checkout_confirmation') in p.url,p.url
    assert total in p.locator('body').inner_text(),total
    submit('checkout_confirmation')
    assert 'checkout_success' in p.url,p.url
    rows=sql('select orders_id,order_total,payment_module_code,is_guest_order,customers_email_address from orders where orders_id>%s',(prev,))
    assert len(rows)==1,rows
    oid,paid,pay,flag,recipient=rows[0]
    assert paid==expected and pay=='moneyorder' and bool(int(flag))==(who=='guest') and recipient==address,rows
    products=sql('select products_id,products_quantity,final_price from orders_products where orders_id=%s',(oid,))
    assert products==((2,units,gross),),products
    if qty:
        assert sql('select options_values_price from orders_products_attributes where orders_id=%s',(oid,)),oid
    amounts=dict(sql('select class,value from orders_total where orders_id=%s',(oid,)))
    assert amounts['ot_total']==expected and amounts['ot_shipping']==5 and amounts['ot_subtotal']==gross*units,amounts
    assert abs(amounts.get('ot_gpu',0))==gross*units+5-expected,amounts
    assert sql('select count(*) from orders_status_history where orders_id=%s',(oid,))[0][0]
    deduction=(gross-net)*units
    if deduction:
        assert sql("select title from orders_total where orders_id=%s and class='ot_gpu'",(oid,))[0][0]==title+':'
    print('PASS',template,opc,who,mode,qty,oid,paid,pay,checkmail(before,address,total,oid,deduction))
translations=Path('zc_plugins/GroupPricingUnlimited/languages')
translations.mkdir(exist_ok=True)
(translations/'english.php').write_text('''<?php return ["title"=>"Remise d'équipe"];''')
sql('UPDATE address_book SET entry_zone_id=19 WHERE entry_city="Atlanta"')
with sync_playwright() as pw:
    browser=pw.chromium.launch(executable_path=shutil.which('google-chrome'),headless=True)
    failed=0
    for template in ['responsive_classic','bootstrap']:
        for opc in [False,True]:
            scenarios=[('member','Checkout',0),('member','Product',0),('guest' if opc else 'control','Checkout',0)]
            if opc: scenarios.append(('guest','Product',0))
            else: scenarios.append(('member','Off',0))
            scenarios.extend([('member','Product',1),('member','Checkout',3),('member','Product',3)])
            for who,mode,qty in scenarios:
                ctx=browser.new_context()
                p=ctx.new_page()
                p.set_default_timeout(3500)
                p.on('pageerror',lambda e: print('JS',str(e)[:140]))
                p.on('dialog',lambda d:(print('dialog',d.message[:180]),d.accept()))
                try:
                    run(template,opc,who,mode,qty)
                except Exception as e:
                    failed+=1
                    print('FAIL',repr(e)[:300],p.url.split('&zenid')[0])
                    print("MESSAGES",p.locator(".messageStackError,.alert-danger,#messages-bill,#messages-guest").all_text_contents()); print('BODY',p.locator('body').inner_text()[0:350],p.locator("body").inner_text()[-780:])
                    print('FIELDS',p.locator('form,input:visible,select:visible,button:visible').evaluate_all('els=>els.map(e=>e.name||e.id||e.type).slice(-42)'))
                    if failed>=5: raise
                finally:
                    ctx.close()
    browser.close()
    assert not failed,failed
