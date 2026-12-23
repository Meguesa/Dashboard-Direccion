"""Regression tests for changing SharePoint versions and exact deployment."""
import base64,hashlib,hmac,json,subprocess,tempfile,time
from pathlib import Path
root=Path(__file__).resolve().parent
repo=root.parent.parent
before=(root/"snapshot-before.php.txt").read_text()
after=(root/"snapshot-after.php.txt").read_text()
source=(repo/"cpanel-preview-20261105/private-code/ingresos_engine.php").read_text()
assert source.count(after)==1 and source.count(before)==0
with tempfile.TemporaryDirectory() as tmp:
    base=Path(tmp).resolve()
    p=base/"test-process.php"
    p.write_text("""<?php
declare(strict_types=1);
const HS_DIR=__DIR__;
const HS_BUILD='test';
const HS_RULES=1;
const JJP_COBRANZA_DRIVE_ID='fixture';
function hsCacheName(string $m):string{return 'cache_'.$m;}
function hsRead(string $name):array{global $cache;return $cache;}
function hsWrite(string $name,array $data):void{global $cache,$writes;$cache=$data;$writes++;}
function hsNow():string{return gmdate('c');}
function hsGraph(string $path,string $token):array{
    global $tags;
    if(!$tags)throw new RuntimeException('Unexpected Graph call');
    return ['eTag'=>array_shift($tags),'size'=>100,'lastModifiedDateTime'=>'2026-12-23T20:15:00Z'];
}
function hsSnapshotDownload(string $drive,array $meta,string $token):array{
    global $downloads,$temps;
    if(!$downloads)throw new RuntimeException('Unexpected download');
    $mode=array_shift($downloads);$p=tempnam(HS_DIR,'fixture_');$temps[]=$p;
    return ['temporal'=>$p,'version'=>null,'metodo'=>$mode==='fallback'?'version_guardada_tras_reintentos':'contenido_actual_guardado','fechaDatosUTC'=>'2026-12-23T20:15:00Z','sha256'=>str_repeat('a',64),'tamanoBytes'=>100,'nuevaVersionPendiente'=>$mode!=='stable'];
}
function hsAudit(string $file,string $month):array{
    global $audits,$auditCalls;
    if(!$audits)throw new RuntimeException('Unexpected audit');
    $auditCalls++;
    return ['validado'=>array_shift($audits),'filasMetaCaratula'=>[1,2,3],'movimientos'=>[['fixture'=>1]]];
}
function check(bool $condition,string $msg):void{if(!$condition)throw new RuntimeException($msg);}
function scenario(array $t,array $d,array $a):array{
    global $cache,$tags,$downloads,$audits,$writes,$auditCalls,$temps;
    $cache=['reglasVersion'=>HS_RULES,'excel'=>['etag'=>'old'],'generadoUTC'=>'2026-12-23T17:30:00Z','auditoria'=>['validado'=>true,'filasMetaCaratula'=>[1,2,3]]];
    $tags=$t;$downloads=$d;$audits=$a;$writes=0;$auditCalls=0;$temps=[];
    $r=hsProcess('2026-12',['id'=>'fixture','nombre'=>'fixture.xlsx'],'token');
    check(!$tags&&!$downloads&&!$audits,'Unused mock calls');
    foreach($temps as $p)check(!file_exists($p),'Leaked temp file');
    return [$r,$cache,$writes,$auditCalls];
}
"""+after+"""
// Autosave during the first download; retry the current version, then audit.
[$r,$c,$w,$a]=scenario(['A','B','B','B','B'],['stable','stable'],[true]);
check($r['estado']==='validado'&&$c['excel']['etag']==='B'&&$w===1&&$a===1,'Retry did not recover');
// Local audit is stable even when a newer remote version arrives after download.
[$r,$c,$w,$a]=scenario(['A','A','B','B','B','B'],['stable','stable'],[true,true]);
check($r['estado']==='validado'&&$c['excel']['etag']==='B'&&$w===2,'Post-audit retry did not recover');
// After a successful audit, a second unstable download cannot erase the safe cut.
[$r,$c,$w,$a]=scenario(['A','A','B','B','C'],['stable','stable'],[true]);
check($r['nuevaVersionPendiente']&&$c['excel']['etag']==='A'&&$w===1&&$a===1,'Lost coherent snapshot');
// Continuous mutation must not publish unbound copies or falsify freshness.
[$r,$c,$w,$a]=scenario(['A','B','B','C'],['stable','stable'],[]);
check($r['nuevaVersionPendiente']&&$c['excel']['etag']==='old'&&$w===0&&$a===0,'Unstable copy accepted');
// Mismatched byte count and fallback are rejected even with a stable eTag.
[$r,$c,$w,$a]=scenario(['A','A','A','A'],['size','fallback'],[]);
check($r['nuevaVersionPendiente']&&$w===0&&$a===0,'Invalid download accepted');
// Failed accounting audit must not overwrite previous data.
[$r,$c,$w,$a]=scenario(['A','A','A'],['stable'],[false]);
check($r['estado']==='ultima_validada_con_incidencia'&&$c['excel']['etag']==='old'&&$w===0,'Failed audit replaced cache');
// If the existing certified snapshot matches SharePoint, no download is required.
[$r,$c,$w,$a]=scenario(['old'],[],[]);
check($r['estado']==='validado'&&$w===0&&$a===0&&!$r['nuevaVersionPendiente'],'Unchanged eTag not certified');
echo "Income: retry, audit, stable snapshot, integrity, pending and cache reuse verified.\\n";
""")
    subprocess.run(["php",str(p)],check=True)
    # The install procedure must preserve all code outside the known function.
    engine=base/"ingresos_engine.php"
    original="<?php\n// fixture before\n"+before+"// fixture after\n"
    engine.write_text(original)
    proof="a"*64
    template=(root/"install.template.php").read_text().replace("/home/juanpab1/bi-ingresos-privado",str(base))
    vals={"TAG":"1-1","BACKUP_TAG":"1-1","PROOF_HASH":hashlib.sha256(proof.encode()).hexdigest(),"EXPIRES":str(int(time.time())+600),
          "BEFORE_B64":base64.b64encode(before.encode()).decode(),"AFTER_B64":base64.b64encode(after.encode()).decode()}
    for k,v in vals.items():template=template.replace("__"+k+"__",v)
    installer=base/"installer.php";installer.write_text(template)
    def install():
        js=subprocess.check_output(["php","-r",'$_SERVER["REQUEST_METHOD"]="POST";$_POST["proof"]="'+proof+'";require '+json.dumps(str(installer))+";"],text=True)
        envelope=json.loads(js)
        assert hmac.compare_digest(envelope["firma"],hmac.new(proof.encode(),envelope["payload"].encode(),hashlib.sha256).hexdigest())
        return json.loads(envelope["payload"])
    r=install();assert r["ok"] and r["estado"]=="APLICADO"
    assert engine.read_text()==original.replace(before,after)
    assert (base/"ingresos_engine.php.pre-estabilidad-1-1.bak").read_text()==original
    r=install();assert r["ok"] and r["estado"]=="YA_APLICADO"
    engine.write_text("<?php\n// different engine")
    r=install();assert not r["ok"] and r["error"]=="FUNCION_GITHUB_NO_COINCIDE"
    assert engine.read_text()=="<?php\n// different engine"
    print("Installer: exact function, backup, idempotence and fail-closed verified.")
