<?php
declare(strict_types=1);
namespace KodPazar\Http;
use KodPazar\Core\Security;
final class View {
    public static function e($v): string {return htmlspecialchars((string)$v,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');}
    public static function url(string $route,array $params=[]): string {return 'index.php?'.http_build_query(['r'=>$route]+$params);}
    public static function csrf(): string {return '<input type="hidden" name="_csrf" value="'.self::e(Security::csrf()).'">';}
    public static function render(string $template,array $data=[],array $menu=[],?array $user=null): void {
        extract($data,EXTR_SKIP);$flash=$_SESSION['flash']??null;unset($_SESSION['flash']);
        ob_start();require KP_ROOT.'/app/Views/'.$template.'.php';$body=ob_get_clean();require KP_ROOT.'/app/Views/layout.php';
    }
    public static function redirect(string $route,array $params=[]): void {header('Location: '.self::url($route,$params),true,303);exit;}
    public static function field(string $name,string $label,string $type='text',$value='',bool $required=true): string {
        return '<div class="mb-3"><label class="form-label" for="'.self::e($name).'">'.self::e($label).'</label><input class="form-control" id="'.self::e($name).'" name="'.self::e($name).'" type="'.self::e($type).'" value="'.self::e($value).'"'.($required?' required':'').($type==='password'?' autocomplete="new-password"':'').'></div>';
    }
    public static function options(string $name,string $label,array $rows,$selected=null,bool $optional=false): string {
        $s='<div class="mb-3"><label class="form-label" for="'.self::e($name).'">'.self::e($label).'</label><select class="form-select" name="'.self::e($name).'" id="'.self::e($name).'"'.($optional?'':' required').'>';
        if($optional)$s.='<option value="">Seçiniz</option>';foreach($rows as $row)$s.='<option value="'.self::e($row['id']).'"'.((string)$selected===(string)$row['id']?' selected':'').'>'.self::e($row['name']).'</option>';return $s.'</select></div>';
    }
}
