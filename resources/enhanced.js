// Independent Canvas client. Coordinates sent to PHP are in logical CSS pixels.
window.enhancedCaptcha = async function (box, type, receive, level, endpoints={gen:'/gen',check:'/check'}) {
 const text=(key,fallback)=>endpoints.translate?.(key)??fallback
 const post=async(url,data)=>{
  const controller=new AbortController()
  const timer=setTimeout(()=>controller.abort(),15000)
  try{
   const response=await fetch(url,{method:'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify(data),signal:controller.signal})
   if(!response.ok)throw Error('Captcha request failed')
   return await response.json()
  }finally{clearTimeout(timer)}
 }
 function recover(){
  if(!box.isConnected)return
  // A failed check may have consumed the question. Never resend the previous answer.
  const retry=document.createElement('button')
  retry.type='button'
  retry.textContent='↻ '+text('requestFailed','请求失败，点击重新取题')
  retry.onclick=()=>{
   if(endpoints.question)return endpoints.retry()
   retry.disabled=true
   window.enhancedCaptcha(box,type,receive,level,endpoints).catch(recover)
  }
  box.replaceChildren(retry)
 }
 try {

 const response=endpoints.question??await post(endpoints.gen+(endpoints.gen.includes('?')?'&':'?')+'type='+encodeURIComponent(type),{})
 if(!box.isConnected)return
 level(response.level)
 if(response.code!==200){box.textContent=text('unavailable','暂时无法出题，请稍后重试');return}
 const q=response.data, info=q.data
 const puzzle=type==='PUZZLE',scratch=type==='SCRATCH',tile=type==='SLIDER_V2'
 const classic=['SLIDER','ROTATE','CONCAT'].includes(type)
 const slider=classic||type.startsWith('CURVE')||type==='ANGLE',click=['ORDER','ICON','MEANING','PUZZLE','WORD_IMAGE_CLICK'].includes(type)
 const load=async src=>{const img=new Image();img.src=src;await img.decode();return img}
 const bg=await load(q.backgroundImage),piece=q.templateImage?await load(q.templateImage):null
 if(!box.isConnected)return
 box.className='enhanced'
 box.innerHTML='<div class="prompt"></div><canvas width="600" height="'+(slider?480:360)+'"></canvas><div class="actions"></div><div class="feedback"></div>'
 const [prompt,cv,actions,feedback]=box.children
 prompt.textContent=endpoints.hint?.(info.hint)||info.hint||({SLIDER:text('slider','拖动滑杆，将拼块移入缺口'),ROTATE:text('rotate','拖动滑杆，旋转圆盘还原图片'),CONCAT:text('align','拖动滑杆，使上下图片对齐'),WORD_IMAGE_CLICK:text('letters','按顺序点击图中的字母')})[type]||''
 if(piece&&!tile&&!classic){piece.style.height=puzzle?'54px':'32px';prompt.append(piece)}
 const ctx=cv.getContext('2d');ctx.scale(2,2)
 const mask=document.createElement('canvas');mask.width=300;mask.height=180
 const cover=mask.getContext('2d');cover.fillStyle='#9aaebc';cover.fillRect(0,0,300,180)
 cover.fillStyle='#fff';cover.font='bold 18px sans-serif';cover.fillText(text('scratch','在这里刮开'),104,96);cover.globalCompositeOperation='destination-out'
 let tracks=[],start=0,locked=false,active=null,order=[0,1,2,3,4,5],pending=null,code
 const dot=(x,y,r,fill)=>{ctx.fillStyle=fill;ctx.beginPath();ctx.arc(x,y,r,0,Math.PI*2);ctx.fill()}
 function draw(){
  ctx.clearRect(0,0,300,240)
  ctx.drawImage(bg,0,0,300,180)
  const last=tracks.at(-1),x=classic?20+Math.max(0,Math.min(242,(last?.x??0)-(tracks[0]?.x??0))):Math.min(280,Math.max(20,last?.x??20))
  if(puzzle){
   order.forEach((n,i)=>{
    const a=i%3*100,b=Math.floor(i/3)*90
    ctx.drawImage(bg,n%3*200,Math.floor(n/3)*180,200,180,a,b,100,90)
    ctx.strokeStyle=i===pending?'#ffbe49':'#fff';ctx.lineWidth=i===pending?5:1;ctx.strokeRect(a+1,b+1,98,88)
   })
  }else if(click){
   tracks.forEach(({x,y},i)=>{dot(x,y,12,'#0f9073');ctx.fillStyle='white';ctx.textAlign='center';ctx.font='bold 14px sans-serif';ctx.fillText(i+1,x,y+5)})
  }else if(slider){
   if(classic){
    const dx=Math.min(242,Math.max(0,(last?.x??0)-(tracks[0]?.x??0)))
    if(type==='ROTATE'){
     ctx.save();ctx.translate(150,90);ctx.rotate(dx*2*Math.PI/242);ctx.drawImage(piece,-90,-90,180,180);ctx.restore()
    }else if(type==='SLIDER')ctx.drawImage(piece,dx,0,54,180)
    else{
     const height=(360-info.randomY)/2
     ctx.drawImage(bg,0,0,600,height*2,dx,0,300,height)
     ctx.drawImage(bg,0,0,600,height*2,dx-300,0,300,height)
    }
   }else if(type==='ANGLE'){
    const a=(x-20)*Math.PI/180
    ctx.beginPath();ctx.moveTo(150,90);ctx.lineTo(150+60*Math.cos(a),90+60*Math.sin(a));ctx.strokeStyle='white';ctx.lineWidth=3;ctx.stroke();dot(150,90,6,'white')
   }else dot(x,info.path[x-20],7,'white')
   ctx.fillStyle='#dce7eb';ctx.fillRect(20,208,classic?242:260,5);ctx.fillStyle='#128877';ctx.fillRect(20,208,x-20,5)
   dot(x,210,17,'#128877');ctx.fillStyle='white';ctx.font='bold 18px sans-serif';ctx.textAlign='center';ctx.fillText('›',x,216)
  }else if(tile){
   const px=(last?.x??35)-24,py=(last?.y??90)-24
   ctx.drawImage(piece,px,py,48,48);ctx.strokeStyle='white';ctx.lineWidth=2;ctx.strokeRect(px,py,48,48)
  }else if(scratch)ctx.drawImage(mask,0,0)
  else if(tracks.length){
   ctx.beginPath();tracks.forEach(p=>ctx.lineTo(p.x,p.y));ctx.strokeStyle='#ffd474';ctx.lineWidth=4;ctx.stroke()
   dot(last.x,last.y,6,'white')
  }
 }
 function point(e,event){
  const r=cv.getBoundingClientRect(),now=Date.now()
  if(!tracks.length)start=now
  return {x:Math.max(0,Math.min(299,Math.round((e.clientX-r.left)*300/r.width))),y:Math.max(0,Math.min(slider?239:179,Math.round((e.clientY-r.top)*cv.height/2/r.height))),t:now-start,type:event}
 }
 async function submit(){
  if(locked)return
  if(puzzle&&(pending!==null||tracks.length<4)){feedback.textContent=text('swap','至少交换两次，并完成当前交换');return}
  if(click&&!puzzle&&tracks.length!==(type==='ORDER'?4:3)){feedback.textContent=text('select','请按提示完成点选');return}
  if(scratch&&(!/^\d{4}$/.test(code.value)||tracks.length<3)){feedback.textContent=text('uncover','请先刮开并填写四位数字');return}
  locked=true;feedback.textContent=text('verifying','正在校验…')
  const list=tracks.map(p=>({...p}))
  if(scratch)list.at(-1).type='up'
  try{
   const payload={id:q.id,data:{startTime:start,stopTime:Date.now(),trackList:list,code:code?.value}}
   const res=endpoints.submit?await endpoints.submit(payload):await post(endpoints.check,payload)
   feedback.textContent=res.code===200?text('passed','验证通过'):text('failed','未通过，请换一题')
   receive(res)
  }catch{if(endpoints.question&&!endpoints.retry){feedback.textContent=text('requestFailed','请求失败，请换一题');receive({code:4001,data:null})}else recover()}
 }
 function add(p){
  if(scratch){cover.beginPath();cover.arc(p.x,p.y,21,0,Math.PI*2);cover.fill()}
  // Bound both the draw cost and JSON size. Preserve endpoints and all click pairs.
  if(!click&&tracks.length>=2048){
   tracks=tracks.filter((_,i)=>i%2===0||i===tracks.length-1)
  }
  tracks.push(p);draw()
 }
 cv.onpointerdown=e=>{
  if(locked||active!==null)return
  feedback.textContent=''
  const p=point(e,click?'click':tracks.length?'move':'down')
  if(click){
   if(tracks.length>=2048){feedback.textContent=text('reset','请重置');return}
   if(puzzle){
    const cell=Math.floor(p.y/90)*3+Math.floor(p.x/100)
    if(pending===null)pending=cell
    else{[order[cell],order[pending]]=[order[pending],order[cell]];pending=null}
   }else if(tracks.length>=(type==='ORDER'?4:3))return
   add(p);return
  }
  if((slider&&Math.hypot(p.x-20,p.y-210)>18)||(tile&&Math.hypot(p.x-35,p.y-90)>34)){feedback.textContent=slider?text('startSlider','请从绿色滑杆按钮开始'):text('startTile','请按住左侧拼块');return}
  active=e.pointerId;cv.setPointerCapture(active);add(p)
 }
 cv.onpointermove=e=>{if(active===e.pointerId&&!locked)add(point(e,'move'))}
 cv.onpointerup=e=>{if(active!==e.pointerId||locked)return;active=null;add(point(e,scratch?'move':'up'));if(!scratch)submit()}
 cv.onpointercancel=()=>{active=null;if(!scratch){tracks=[];draw()}}
 function button(label,fn){const b=document.createElement('button');b.type='button';b.textContent=label;b.onclick=fn;actions.append(b)}
 if(scratch){code=document.createElement('input');code.inputMode='numeric';code.maxLength=4;code.placeholder=text('digits','四位数字');actions.append(code)}
 if(click)button(text('reset','重置'),()=>{if(!locked){tracks=[];pending=null;order=[0,1,2,3,4,5];draw()}})
 if(click||scratch)button(text('verify','确认验证'),submit)
 draw()
 }catch(error){if(endpoints.question)throw error;recover()}
}
