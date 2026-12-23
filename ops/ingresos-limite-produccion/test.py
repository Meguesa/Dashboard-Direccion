"""Check the exact source patch and PHP download integrity using synthetic ZIPs."""
import base64,hashlib,hmac,json,subprocess,tempfile,time
from pathlib import Path
root=Path(__file__).resolve().parent
repo=root.parent.parent
before=(root/"snapshot-before.php.txt").read_text()
after=(root/"snapshot-after.php.txt").read_text()
source=(repo/"cpanel-preview-20261105/private-code/ingresos_engine.php").read_text()
assert source.count(after)==1 and source.count(before)==0
assert after.replace("    // Cobranza has monthly originals larger than 60 MB; retain the prior\n    // cap for every other drive and all existing integrity checks.\n    $maxBytes=$drive===JJP_COBRANZA_DRIVE_ID?120000000:JJP_MAX_XLSX_BYTES;\n    if($drive===JJP_COBRANZA_DRIVE_ID&&(int)($meta['size']??0)>$maxBytes)\n        throw new RuntimeException('Copia incompleta o fuera de límite.');\n","").replace("$bytes>$maxBytes","$bytes>JJP_MAX_XLSX_BYTES")==before
with tempfile.TemporaryDirectory() as tmp:
    base=Path(tmp).resolve()
    p=base/"test-snapshot.php"
    p.write_text("""<?php
declare(strict_types=1);
const HS_DIR=__DIR__;
const JJP_COBRANZA_DRIVE_ID='cobranza';
const JJP_MAX_XLSX_BYTES=60000000;
$fixture=__DIR__.'/fixture.zip';
$payload=__DIR__.'/payload.bin';
$f=fopen($payload,'wb');ftruncate($f,80249092);fclose($f);
$zip=new ZipArchive();if($zip->open($fixture,ZipArchive::CREATE)!==true)throw new RuntimeException('fixture');
$zip->addFile($payload,'xl/media/fixture.bin');$zip->setCompressionName('xl/media/fixture.bin',ZipArchive::CM_STORE);$zip->close();
$badLength=false;$calls=0;
function hsRequest(string $url,array $headers=[],?string $dest=null):array{
    global $fixture,$badLength,$calls;
    $calls++;
    if($dest===null||!copy($fixture,$dest))throw new RuntimeException('fixture copy');
    return ['status'=>200,'headers'=>['content-length'=>(string)(filesize($fixture)+($badLength?1:0))],'intentos'=>1];
}
function hsRemoteJson(string $drive,string $p,string $token):array{throw new RuntimeException('unexpected fallback');}
function reject(callable $f):void{try{$f();}catch(RuntimeException $e){if($e->getMessage()==='Copia incompleta o fuera de límite.')return;throw $e;}throw new RuntimeException('expected rejection');}
"""+after+"""
$meta=['id'=>'fixture','size'=>filesize($fixture),'@microsoft.graph.downloadUrl'=>'https://fixture.invalid'];
$ok=hsSnapshotDownload('cobranza',$meta,'fixture');
if($ok['tamanoBytes']<=60000000||$ok['nuevaVersionPendiente'])throw new RuntimeException('80 MB not accepted');
unlink($ok['temporal']);
reject(fn()=>hsSnapshotDownload('finanzas',$meta,'fixture'));
$badLength=true;
reject(fn()=>hsSnapshotDownload('cobranza',$meta,'fixture'));
$badLength=false;
$over=$meta;$over['size']=120000001;$oldCalls=$calls;
reject(fn()=>hsSnapshotDownload('cobranza',$over,'fixture'));
if($oldCalls!==$calls)throw new RuntimeException('overlimit download started');
$changed=$meta;$changed['size']++;
$actual=hsSnapshotDownload('cobranza',$changed,'fixture');
if(!$actual['nuevaVersionPendiente'])throw new RuntimeException('size mismatch was not marked pending');
unlink($actual['temporal']);
echo "80 MB accepted; 60 MB cap unaffected for other drives; 120 MB cap and integrity retained.\\n";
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
    assert (base/"ingresos_engine.php.pre-limite-120mb-1-1.bak").read_text()==original
    r=install();assert r["ok"] and r["estado"]=="YA_APLICADO"
    engine.write_text("<?php\n// different engine")
    r=install();assert not r["ok"] and r["error"]=="FUNCION_GITHUB_NO_COINCIDE"
    assert engine.read_text()=="<?php\n// different engine"
    print("Installer: exact function, backup, idempotence and fail-closed verified.")
