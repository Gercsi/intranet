<?php

declare(strict_types=1);

namespace Intranet\Modules\Ticket\Services;

use Intranet\Core\Http\UploadedFile;
use Intranet\Modules\Ticket\Repositories\TicketFileRepository;
use RuntimeException;

final class TicketFileStorage
{
    private const ALLOWED=['image/jpeg'=>'jpg','image/png'=>'png','image/webp'=>'webp','application/pdf'=>'pdf','application/vnd.openxmlformats-officedocument.wordprocessingml.document'=>'docx','application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'=>'xlsx','application/vnd.openxmlformats-officedocument.presentationml.presentation'=>'pptx','text/plain'=>'txt'];
    public function __construct(private readonly string $rootPath,private readonly int $maxBytes,private readonly string $environment,private readonly TicketFileRepository $files)
    {
    }
    public function storeAndAttach(UploadedFile $upload,int $ticketId,int $userId,?int $commentId=null): int
    {
        if(!$upload->isValid()){throw new RuntimeException('Invalid uploaded file.');}if($upload->size<=0||$upload->size>$this->maxBytes){throw new RuntimeException('Uploaded file exceeds size limit.');}$mime=(new \finfo(FILEINFO_MIME_TYPE))->file($upload->temporaryPath);if(!is_string($mime)||!isset(self::ALLOWED[$mime])){throw new RuntimeException('Uploaded file type is not allowed.');}
        $relative='tickets/'.gmdate('Y/m');$directory=rtrim($this->rootPath,'/\\').DIRECTORY_SEPARATOR.str_replace('/',DIRECTORY_SEPARATOR,$relative);if(!is_dir($directory)&&!mkdir($directory,0770,true)&&!is_dir($directory)){throw new RuntimeException('Cannot create upload directory.');}$name=bin2hex(random_bytes(24)).'.'.self::ALLOWED[$mime];$destination=$directory.DIRECTORY_SEPARATOR.$name;$moved=move_uploaded_file($upload->temporaryPath,$destination);if(!$moved&&$this->environment==='testing'){$moved=copy($upload->temporaryPath,$destination);}if(!$moved){throw new RuntimeException('Cannot store uploaded file.');}
        try{$id=$this->files->createStoredFile(['path'=>$relative,'random'=>$name,'original'=>mb_substr(basename(str_replace('\\','/',$upload->clientName)),0,255),'mime'=>$mime,'extension'=>self::ALLOWED[$mime],'size'=>filesize($destination),'sha256'=>hash_file('sha256',$destination)],$userId);$this->files->attach($ticketId,$id,$commentId);return$id;}catch(\Throwable $e){@unlink($destination);throw$e;}
    }
    /** @param array<string,mixed> $file */
    public function absolutePath(array $file): string { $path=rtrim($this->rootPath,'/\\').DIRECTORY_SEPARATOR.str_replace(['/','\\'],DIRECTORY_SEPARATOR,(string)$file['storage_path']).DIRECTORY_SEPARATOR.basename((string)$file['random_name']);$root=realpath($this->rootPath);$real=realpath($path);if($root===false||$real===false||!str_starts_with($real,$root.DIRECTORY_SEPARATOR)){throw new RuntimeException('Stored file path is invalid.');}return$real; }
}
