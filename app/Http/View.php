<?php
declare(strict_types=1);
namespace KodPazar\Http;
use KodPazar\Core\Security;
final class View {
    private static array $fieldIds = [];
    private static function fieldId(string $id): string {
        $candidate=$id;$suffix=2;
        while(isset(self::$fieldIds[$candidate]))$candidate=$id.'--kp-'.$suffix++;
        self::$fieldIds[$candidate]=true;
        return $candidate;
    }
    public static function e($v): string {return htmlspecialchars((string)$v,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');}
    public static function url(string $route,array $params=[]): string {return RouteUrl::url($route,$params);}
    public static function asset(string $file): string {return AssetUrl::url($file);}
    public static function csrf(): string {return '<input type="hidden" name="_csrf" value="'.self::e(Security::csrf()).'">';}
    public static function render(string $template,array $data=[],array $menu=[],?array $user=null): void {
        if(!headers_sent())header('Content-Type: text/html; charset=UTF-8');
        self::$fieldIds=[];
        extract($data,EXTR_SKIP);$flash=$_SESSION['flash']??null;if(isset($_SESSION))unset($_SESSION['flash']);
        ob_start();require KP_ROOT.'/app/Views/'.$template.'.php';$body=ob_get_clean();require KP_ROOT.'/app/Views/layout.php';
    }
    public static function redirect(string $route,array $params=[]): void {header('Location: '.self::url($route,$params),true,303);exit;}
    public static function field(string $name,string $label,string $type='text',$value='',bool $required=true,?string $id=null,?string $autocomplete=null): string {
        $id=self::fieldId($id??$name);
        return '<div class="mb-3"><label class="form-label" for="'.self::e($id).'">'.self::e($label).'</label><input class="form-control" id="'.self::e($id).'" name="'.self::e($name).'" type="'.self::e($type).'" value="'.self::e($value).'"'.($required?' required':'').($autocomplete!==null?' autocomplete="'.self::e($autocomplete).'"':($type==='password'?' autocomplete="new-password"':'')).'></div>';
    }
    public static function richText(string $name,string $label,string $value): string {
        $id='rich-'.bin2hex(random_bytes(8));
        $safe=\KodPazar\Domain\DescriptionMarkup::sanitize($value);
        $s='<div data-rich-editor class="mb-3"><label class="form-label" for="'.$id.'">'.self::e($label).'</label>';
        $s.='<textarea class="form-control" id="'.$id.'" name="'.self::e($name).'" rows="4" data-rich-source>'.self::e($safe).'</textarea>';
        $s.='<div data-rich-toolbar hidden class="d-flex flex-wrap gap-1 mb-2">';
        foreach(['bold'=>'Kalın','italic'=>'İtalik','underline'=>'Altı çizili','insertUnorderedList'=>'Madde listesi','insertOrderedList'=>'Numaralı liste','formatBlock'=>'Başlık','removeFormat'=>'Biçimi temizle'] as $cmd=>$text){
            $s.='<button type="button" class="btn btn-sm btn-outline-secondary" data-rich-command="'.$cmd.'">'.self::e($text).'</button>';
        }
        return $s.'</div><div data-rich-content hidden contenteditable="true" class="form-control p-3 rich-content" role="textbox" aria-multiline="true" aria-label="'.self::e($label).'">'.$safe.'</div></div>';
    }
    public static function options(string $name,string $label,array $rows,$selected=null,bool $optional=false,?string $id=null): string {
        $id=self::fieldId($id??$name);
        $s='<div class="mb-3"><label class="form-label" for="'.self::e($id).'">'.self::e($label).'</label><select class="form-select" name="'.self::e($name).'" id="'.self::e($id).'"'.($optional?'':' required').'>';
        if($optional)$s.='<option value="">Seçiniz</option>';foreach($rows as $row)$s.='<option value="'.self::e($row['id']).'"'.((string)$selected===(string)$row['id']?' selected':'').'>'.self::e($row['name']).'</option>';return $s.'</select></div>';
    }
}
