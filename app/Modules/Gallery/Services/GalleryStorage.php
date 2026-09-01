<?php

declare(strict_types=1);

namespace Intranet\Modules\Gallery\Services;

use Intranet\Core\Http\UploadedFile;
use Intranet\Modules\Gallery\Repositories\GalleryRepository;
use RuntimeException;

final class GalleryStorage
{
    private const ALLOWED=['image/jpeg'=>'jpg','image/png'=>'png','image/webp'=>'webp'];
    public function __construct(private readonly string$root,private readonly int$maxBytes,private readonly string$env,private readonly GalleryRepository$repo){}
    public function store(UploadedFile$u,int$gallery,int$user,int$sort):int{if(!$u->isValid()||$u->size<1||$u->size>$this->maxBytes)throw new RuntimeException('Érvénytelen vagy túl nagy kép.');$mime=(new \finfo(FILEINFO_MIME_TYPE))->file($u->temporaryPath);if(!is_string($mime)||!isset(self::ALLOWED[$mime]))throw new RuntimeException('Csak JPG, PNG vagy WebP kép tölthető fel.');$rel='gallery/'.gmdate('Y/m');$dir=rtrim($this->root,'/\\').DIRECTORY_SEPARATOR.str_replace('/',DIRECTORY_SEPARATOR,$rel);if(!is_dir($dir)&&!mkdir($dir,0770,true)&&!is_dir($dir))throw new RuntimeException('A galéria könyvtár nem hozható létre.');$name=bin2hex(random_bytes(24)).'.'.self::ALLOWED[$mime];$dest=$dir.DIRECTORY_SEPARATOR.$name;$moved=move_uploaded_file($u->temporaryPath,$dest);if(!$moved&&$this->env==='testing')$moved=copy($u->temporaryPath,$dest);if(!$moved)throw new RuntimeException('A kép nem menthető.');try{$file=$this->repo->createFile(['path'=>$rel,'random'=>$name,'original'=>mb_substr(basename(str_replace('\\','/',$u->clientName)),0,255),'mime'=>$mime,'extension'=>self::ALLOWED[$mime],'size'=>filesize($dest),'sha256'=>hash_file('sha256',$dest)],$user);$thumb=$this->thumbnail($dest,$rel,$mime,$user);return$this->repo->attach($gallery,$file,$thumb,'',$sort);}catch(\Throwable$e){@unlink($dest);throw$e;}}
    /** @param array<string,mixed>$file */ public function path(array$file):string{$p=rtrim($this->root,'/\\').DIRECTORY_SEPARATOR.str_replace(['/','\\'],DIRECTORY_SEPARATOR,(string)$file['storage_path']).DIRECTORY_SEPARATOR.basename((string)$file['random_name']);$root=realpath($this->root);$real=realpath($p);if($root===false||$real===false||!str_starts_with($real,$root.DIRECTORY_SEPARATOR))throw new RuntimeException('Érvénytelen fájlútvonal.');return$real;}
    private function thumbnail(string$source,string$rel,string$mime,int$user):?int{if(!extension_loaded('gd'))return null;$create=match($mime){'image/jpeg'=>'imagecreatefromjpeg','image/png'=>'imagecreatefrompng','image/webp'=>'imagecreatefromwebp'};if(!function_exists($create))return null;$src=@$create($source);if(!$src)return null;$w=imagesx($src);$h=imagesy($src);$tw=min(480,$w);$th=max(1,(int)round($h*$tw/$w));$dst=imagecreatetruecolor($tw,$th);imagecopyresampled($dst,$src,0,0,0,0,$tw,$th,$w,$h);$name=bin2hex(random_bytes(24)).'.jpg';$dir=dirname($source);$path=$dir.DIRECTORY_SEPARATOR.$name;imagejpeg($dst,$path,82);imagedestroy($dst);imagedestroy($src);return$this->repo->createFile(['path'=>$rel,'random'=>$name,'original'=>'thumbnail.jpg','mime'=>'image/jpeg','extension'=>'jpg','size'=>filesize($path),'sha256'=>hash_file('sha256',$path)],$user);}
}
