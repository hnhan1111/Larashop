from pathlib import Path as P
import os,subprocess as sp,json,time,hashlib,hmac,datetime,secrets,re,sqlite3,urllib.request
import tempfile
source=P(__file__).resolve().parents[2]
os.chdir(tempfile.mkdtemp(prefix='ls-ui-'))
print('Output',P.cwd())
from playwright.sync_api import sync_playwright
root=P.cwd()
base='http://127.0.0.1:18764'
evidence=root/'evidence'; evidence.mkdir(exist_ok=True)
pw=secrets.token_hex(14)
secret=secrets.token_hex(24)
db=root/('e2e-'+secrets.token_hex(4)+'.sqlite')
db.touch()
env=dict(os.environ,APP_ENV='local',APP_KEY=secrets.token_hex(16),APP_DEBUG='false',APP_URL=base,DB_CONNECTION='sqlite',DB_DATABASE=db.as_posix(),DB_URL='',SEPAY_MODE='simulation',SEPAY_WEBHOOK_SECRET=secret,SEPAY_GATEWAY='DemoBank',SHOP_BANK_NAME='DemoBank',SHOP_BANK_HOLDER='SIMULATION',SHOP_BANK_ACCOUNT='000123',CACHE_STORE='database',SESSION_DRIVER='database',DEMO_PASS=pw)
if (source/'.env').exists():raise RuntimeError('Use a clean copy without .env')
assert not (source/'bootstrap/cache/config.php').exists()
def php(*args):
 sp.run(['php',*args],env=env,cwd=source,check=True,stdout=sp.DEVNULL)
php('artisan','migrate')
php('artisan','db:seed','--class=MenswearCatalogSeeder')
php('-r',r"""require 'vendor/autoload.php'; $app=require 'bootstrap/app.php';$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
foreach(['customer','owner','reviewer','admin'] as $role){
$user=new App\Models\User;
$user->forceFill(['name'=>'Demo '.ucfirst($role),'email'=>$role.'@example.test','password'=>getenv('DEMO_PASS'),'role'=>$role==='reviewer'?'owner':$role,'active'=>true])->save();
}""")
env.pop('DEMO_PASS')
server=sp.Popen(['php','-S','127.0.0.1:18764','../vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php'],cwd=source/'public',env=env,stdout=sp.DEVNULL,stderr=open('server.out','w'))
def event(id,amount,memo):
 raw=json.dumps(dict(id=id,accountNumber='000123',gateway='DemoBank',transactionDate=datetime.datetime.now().strftime('%Y-%m-%d %H:%M:%S'),subAccount=None,code=None,content=memo,transferType='in',transferAmount=amount,accumulated=0,referenceCode='SIM'+str(id),description='LOCAL SIMULATION')).encode()
 ts=str(int(time.time()))
 sig=hmac.new(secret.encode(),ts.encode()+b'.'+raw,hashlib.sha256).hexdigest()
 r=urllib.request.urlopen(urllib.request.Request(base+'/payments/sepay/webhook',raw,{'Content-Type':'application/json','X-SePay-Timestamp':ts,'X-SePay-Signature':'sha256='+sig}))
 assert json.load(r)['success']
 print('Webhook',id,amount,r.status)
def page(role):
 p=b.new_page(viewport={'width':1366,'height':950},permissions=['clipboard-read','clipboard-write'])
 p.set_default_timeout(18000)
 p.on('pageerror',lambda e:print('JS ERROR',str(e)[:100]))
 p.goto(base+'/dang-nhap')
 p.fill('#email',role+'@example.test')
 p.fill('#password',pw)
 p.locator('#password').press('Enter')
 p.wait_for_url(lambda url:'dang-nhap' not in url)
 return p
def shot(p,name,full=False):
 p.wait_for_timeout(280)
 width,sw=p.evaluate('[innerWidth,document.documentElement.scrollWidth]')
 print(name,width,sw,p.url.replace(base,''),p.title())
 assert width+1>=sw
 p.screenshot(path=evidence/(name+'.png'),full_page=full)
def click(p,label):
 p.locator('button').filter(has_text=label).first.click()
def run():
 global b
 b=play.chromium.launch(channel='chrome',headless=True)
 p=page('customer')
 p.goto(base+'/');shot(p,'01-home')
 p.goto(base+'/san-pham');shot(p,'02-catalog')
 p.goto(base+'/san-pham/ls-rider')
 for s in p.locator('[data-option]').all():
  s.select_option(value=s.locator('option:not([disabled])').evaluate_all("oo=>oo.find(o=>o.value).value"))
 shot(p,'03-product')
 click(p,'Thêm vào giỏ')
 p.wait_for_timeout(800)
 p.goto(base+'/gio-hang');shot(p,'04-cart')
 p.goto(base+'/dat-hang')
 p.fill('#ship-phone','0900000000');p.fill('#ship-address','Địa chỉ mô phỏng, Hải Phòng')
 p.check('[value=bank]')
 assert 'VNPay' not in p.inner_text('body')
 shot(p,'05-checkout',True)
 click(p,'Xác nhận đặt hàng')
 p.wait_for_url('**/don-hang/*')
 p.wait_for_function("document.querySelector('canvas[data-demo-qr]')?.width===240")
 order=p.url.split('/')[-1]
 qr=p.get_attribute('[data-demo-qr]','data-demo-qr')
 print('SIMULATION QR',qr)
 code=qr.split('|')[-1];total=int(qr.split('|')[-2])
 for btn in p.locator('[data-copy]').all():
  btn.click()
  p.wait_for_timeout(120)
  assert p.evaluate('navigator.clipboard.readText()')==btn.get_attribute('data-copy')
 p.evaluate('scrollTo(0,0)')
 shot(p,'06-qr',True)
 for w in [390,768,1366]:
  p.set_viewport_size({'width':w,'height':920})
  shot(p,'07-screen-'+str(w),True)
 event(501,300000,code)
 p.wait_for_selector('canvas[data-demo-qr*="|'+str(total-300000)+'|"]',timeout=24000)
 shot(p,'08-partial',True)
 event(502,total-300000,'CK '+code)
 p.get_by_text('Đã thanh toán đủ.',exact=False).wait_for(timeout=24000)
 shot(p,'09-paid',True)
 event(503,50000,code)
 p.get_by_text('Đã nhận thừa',exact=False).wait_for(timeout=24000)
 shot(p,'10-excess',True)
 p.goto(base+'/don-hang');shot(p,'11-orders')
 event(504,20000,'CK SAI NOI DUNG')
 a=page('owner')
 a.goto(base+'/admin');shot(a,'12-dashboard')
 a.goto(base+'/admin/orders');shot(a,'13-admin-orders')
 a.goto(base+'/admin/transactions');shot(a,'14-transactions')
 a.goto(base+'/admin/bank');shot(a,'15-events')
 a.fill('[name=code]',code)
 click(a,'Xem trước');shot(a,'16-preview')
 a.check('[name=verified]');a.fill('input[name=note]','Đối chiếu tham chiếu SIM504')
 click(a,'Gắn và ghi nhận');shot(a,'17-linked')
 a.goto(base+'/admin/orders/'+order);shot(a,'18-review',True)
 a.locator('form[action*="/refund/"] input[name=note]').fill('Khoản dư đã xác minh')
 click(a,'Lập phiếu hoàn');shot(a,'19-refund')
 rev=page('reviewer');rev.goto(base+'/admin/finance')
 rev.fill('[name=note]','Đã kiểm tra khoản dư')
 click(rev,'Duyệt');shot(rev,'20-approved')
 a.reload();a.fill('[name=proof]','SIM-DEMO-001');a.fill('[name=note]','Xác nhận chứng từ mô phỏng')
 click(a,'Xác nhận đã hoàn');shot(a,'21-audit',True)
 tech=page('admin');tech.goto(base+'/admin/system');shot(tech,'22-system')
 assert tech.goto(base+'/admin/bank').status==403
 con=sqlite3.connect(db)
 assert con.execute('select payment_status,paid_amount from orders').fetchone()==('paid',total)
 assert con.execute('select amount,state from refund_requests').fetchone()==(70000,'recorded')
 print('PASS Playwright LOCAL simulation • checkout, clipboard, 3 widths, polling, excess, matching, approval, receipt, RBAC')
 b.close()
try:
 with sync_playwright() as play:
  run()
finally:
 server.terminate();server.wait()
