import base64,io,time,sys
from playwright.sync_api import sync_playwright
from PIL import Image
out='/home/claude/ozman-new/public/templates/showroom/story/demo-sofa/'
import os; os.makedirs(out,exist_ok=True)
only=[int(x) for x in sys.argv[1].split(',')] if len(sys.argv)>1 else None
with sync_playwright() as p:
    b=p.chromium.launch(channel='chrome',args=['--use-gl=angle','--use-angle=swiftshader','--enable-unsafe-swiftshader','--ignore-gpu-blocklist'])
    pg=b.new_page(viewport={'width':1000,'height':1000}); errs=[]; pg.on('pageerror',lambda e: errs.append(str(e)[:200])); pg.on('console',lambda m: errs.append(m.text[:200]) if m.type=='error' else None)
    pg.goto('http://127.0.0.1:8123/_localfonts/story/render.html'); 
    try: pg.wait_for_function('window.ready===true',timeout=90000)
    except Exception as e: print('not ready',errs); raise
    n=pg.evaluate('window.N'); total=0
    for f in (only or range(n)):
        pg.evaluate(f'window.frame({f})') if f==(only or [0])[0] else None
        d=pg.evaluate(f'window.frame({f})')
        im=Image.open(io.BytesIO(base64.b64decode(d.split(',')[1]))).resize((680,680),Image.LANCZOS)
        if only: im.save(f'/home/claude/scratch/story-{f}.png')
        else:
            path=f'{out}f-{f:03d}.webp'; im.save(path,'WEBP',quality=70,method=5); total+=os.path.getsize(path)
    print('frames',n,'bytes',total,errs[:3]); b.close()
