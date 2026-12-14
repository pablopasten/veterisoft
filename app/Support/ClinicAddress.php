<?php
namespace App\Support;

use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class ClinicAddress
{
    public static function prepare(Request $request): void
    {
        $value=$request->input('slug');
        if($value!==null && !is_string($value)) self::invalid();
        $value=trim($value ?? '');
        $automatic=$value==='';
        if($automatic) $value=is_string($request->input('name'))?$request->input('name'):'';
        if(!$automatic && preg_match('~^(?:https?://|(?:www\.)?veterisoft\.cl/)~i',$value)) {
            $url=preg_match('~^https?://~i',$value)?$value:'https://'.$value;
            $parts=parse_url($url);
            if(!$parts || !in_array(strtolower($parts['host']??''),['veterisoft.cl','www.veterisoft.cl'],true)
                || isset($parts['query']) || isset($parts['fragment'])
                || isset($parts['user']) || isset($parts['pass']) || isset($parts['port'])) self::invalid();
            $value=rawurldecode(trim($parts['path']??'','/'));
        }
        if(!$automatic && strpbrk($value,'/\\?#')!==false) self::invalid();
        $slug=Str::slug($automatic?str_replace('/',' ',$value):$value);
        if($automatic && $slug!=='') {
            if(!preg_match('/^[a-z]/',$slug)) $slug='clinica-'.$slug;
            $slug=rtrim(substr($slug,0,60),'-');
            if(strlen($slug)<3) $slug='clinica-'.$slug;
        }
        $request->merge(['slug'=>$slug]);
    }

    public static function rules(): array
    {
        return ['bail','required','string','min:3','max:60','regex:/^[a-z][a-z0-9-]*$/',
            Rule::notIn(['admin','flow','up','contratar','privacidad','terminos','assets','_app','storage','api','login','register','health']),
            'unique:clinics,slug'];
    }

    public static function messages(): array
    {
        return ['slug.required'=>'Escribe el nombre de la clínica o elige una dirección para su portal.',
            'slug.min'=>'La dirección del portal debe tener al menos 3 caracteres.',
            'slug.max'=>'La dirección del portal puede tener como máximo 60 caracteres.',
            'slug.regex'=>'La dirección del portal debe comenzar con una letra y contener solo letras, números y guiones.',
            'slug.not_in'=>'Esa dirección está reservada. Elige otra para la clínica.',
            'slug.unique'=>'Esa dirección del portal ya está en uso. Elige otra.'];
    }

    private static function invalid(): never
    {
        throw ValidationException::withMessages(['slug'=>'Escribe un nombre como «Clínica de Pruebas», una dirección como «clinica-de-pruebas» o su enlace de Veterisoft.']);
    }
}
