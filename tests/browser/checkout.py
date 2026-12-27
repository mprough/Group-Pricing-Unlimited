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
    if zone.count():zone.select_option('18')
    p.locator('#opc-bill-save').click()
    ready()
def checkmail(before,address,total,oid):
    messages=[]
    for file in set(Path('../mail').glob('*.eml'))-before:
        m=email.message_from_bytes(file.read_bytes(),policy=policy.default)
        if address in str(m['To']):
            messages.append(m)
    assert len(messages)==1,('recipient count',len(messages),address)
    m=messages[0]
    parts=[part for part in m.walk() if part.get_content_type() in ['text/plain','text/html']]
    assert parts
    for part in parts:
        txt=part.get_content()
        assert total in txt and str(oid) in txt,(part.get_content_type(),txt[:400])
    return ','.join(a.get_content_type() for a in parts)
def run(template,opc,who,mode):
    print('START',template,opc,who,mode)
    sql('UPDATE template_select SET template_dir=%s',(template,))
    config('SESSION_BLOCK_SPIDERS','False')
    config('CHECKOUT_ONE_ENABLED','true' if opc else 'false')
    config('MODULE_ORDER_TOTAL_GPU_STATUS',mode)
    prev=sql('select coalesce(max(orders_id),0) from orders')[0][0]
    before=set(Path('../mail').glob('*.eml'))
    address=who+'@example.com'
    expected=76 if who=='member' else 105
    total='$%.2f'%expected
    if who!='guest':
        go('login')
        p.locator('form[name=loginForm] input[name=email_address]').fill(address)
        p.locator('form[name=loginForm] input[name=password]').fill('Sample-Test-739!')
        submit('loginForm')
    go('product_info&products_id=2')
    assert '/templates/'+template+'/' in p.content(),template
    submit('cart_quantity')
    go('shopping_cart')
    assert ('$71.00' if who=='member' and mode=='Product' else '$100.00') in p.locator('body').inner_text()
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
    gross=71 if who=='member' and mode=='Product' else 100
    assert products==((2,1,gross),),products
    amounts=dict(sql('select class,value from orders_total where orders_id=%s',(oid,)))
    assert amounts['ot_total']==expected and amounts['ot_shipping']==5 and amounts['ot_subtotal']==gross,amounts
    assert abs(amounts.get('ot_gpu',0))==gross+5-expected,amounts
    assert sql('select count(*) from orders_status_history where orders_id=%s',(oid,))[0][0]
    print('PASS',template,opc,who,mode,oid,paid,pay,checkmail(before,address,total,oid))
with sync_playwright() as pw:
    browser=pw.chromium.launch(executable_path=shutil.which('google-chrome'),headless=True)
    failed=0
    for template in ['responsive_classic','bootstrap']:
        for opc in [False,True]:
            for who,mode in [('member','Checkout'),('member','Product'),('guest' if opc else 'control','Checkout')]:
                ctx=browser.new_context()
                p=ctx.new_page()
                p.set_default_timeout(3500)
                p.on('pageerror',lambda e: print('JS',str(e)[:140]))
                p.on('dialog',lambda d:(print('dialog',d.message[:180]),d.accept()))
                try:
                    run(template,opc,who,mode)
                except Exception as e:
                    failed+=1
                    print('FAIL',repr(e)[:300],p.url.split('&zenid')[0])
                    print("MESSAGES",p.locator(".messageStackError,.alert-danger,#messages-bill,#messages-guest").all_text_contents()); print('BODY',p.locator('body').inner_text()[0:350],p.locator("body").inner_text()[-780:])
                    print('FIELDS',p.locator('form,input:visible,select:visible,button:visible').evaluate_all('els=>els.map(e=>e.name||e.id||e.type).slice(-42)'))
                    break
                finally:
                    ctx.close()
    browser.close()
    assert not failed,failed
