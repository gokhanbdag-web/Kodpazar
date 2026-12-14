<?php
declare(strict_types=1);

$root=dirname(__DIR__).'/app';
$files=new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root,FilesystemIterator::SKIP_DOTS));
$count=0;
foreach($files as $file){
    if($file->getExtension()!=='php')continue;
    $path=$file->getPathname();
    $lines=count(file($path));
    if($lines>300)throw new RuntimeException('PHP file exceeds 300 lines: '.$path);
    $source=file_get_contents($path);
    if(preg_match('/href="<\?=V::e\(V::url\([^"\r\n]*?\?>(?!")/',$source)){
        throw new RuntimeException('Missing closing quote on generated link: '.$path);
    }
    if(!in_array($file->getBasename(),['Installer.php','AccountIdentityMigration.php','AccountCredentials.php','BackupDatabase.php'],true)&&preg_match('/\\b(?:FROM|JOIN|INTO|UPDATE)\\s+users\\b/i',$source))throw new RuntimeException('Legacy shared account query: '.$path);
    $tokens=token_get_all($source);
    $names=[];
    foreach($tokens as $index=>$token){
        if(!is_array($token)||!in_array($token[0],[T_CLASS,T_INTERFACE,T_TRAIT],true))continue;
        // Class-name constants and anonymous classes have no following T_STRING name.
        $next=$index+1;
        while(isset($tokens[$next])&&is_array($tokens[$next])&&in_array($tokens[$next][0],[T_WHITESPACE,T_COMMENT,T_DOC_COMMENT],true))$next++;
        if(isset($tokens[$next])&&is_array($tokens[$next])&&$tokens[$next][0]===T_STRING)$names[]=$tokens[$next][1];
    }
    if(count($names)>1||($names&&$names[0]!==$file->getBasename('.php')))throw new RuntimeException('Named class/interface/trait must have its own matching file: '.$path);
    $count++;
}
echo "$count application PHP files checked\n";
