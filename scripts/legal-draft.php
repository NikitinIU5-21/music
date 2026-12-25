<?php
declare(strict_types=1);
// Draft generator only. Never publishes or changes registration flags.
function operatorFields(string $html): array {
    $patterns=['NAME'=>'~Оператор — (.*?), физическое лицо~u','ADDRESS'=>'~Адрес для обращений — ([^<]+)~u','EMAIL'=>'~mailto:([^"<>]+)~u'];
    $fields=[];
    foreach($patterns as $key=>$pattern){
        if(!preg_match($pattern,$html,$m)) throw new RuntimeException('Missing '.$key);
        $value=trim(html_entity_decode($m[1],ENT_QUOTES|ENT_HTML5,'UTF-8'));
        if($value===''||preg_match('/[\x00-\x1f<>]/',$value)||str_contains($value,'{{')) throw new RuntimeException('Invalid '.$key);
        $fields['{{OPERATOR_'.$key.'}}']=$value;
    }
    if(!filter_var($fields['{{OPERATOR_EMAIL}}'],FILTER_VALIDATE_EMAIL)) throw new RuntimeException('Invalid email');
    return $fields;
}
function renderLegalDrafts(string $root,array $fields): array {
    $result=[];
    foreach(['terms','privacy','personal_data_consent','cookies'] as $type){
        $template=file_get_contents($root.'/'.$type.'.txt');
        if($template===false||!preg_match('//u',$template)) throw new RuntimeException('Invalid template');
        $body=strtr($template,$fields);
        if(str_contains($body,'{{')||!str_contains($body,'НЕ ДЛЯ ПУБЛИКАЦИИ')) throw new RuntimeException('Draft guard failed');
        $result[$type]=$body;
    }
    return $result;
}

/** Values must come from an explicitly reviewed private input, never defaults. */
function legalPolicyFields(array $input): array {
    $keys=['PROCESSORS_AND_LOCATIONS','RETENTION_RULES','TRANSFER_RULES','CONSENT_DURATION'];
    $result=[];
    foreach($keys as $key){
        $value=$input[$key]??null;
        if(!is_string($value)||trim($value)===''||strlen($value)>16000||!preg_match('//u',$value)||str_contains($value,'{{')||preg_match('/[\\x00-\\x08\\x0b\\x0c\\x0e-\\x1f]/',$value)){
            throw new RuntimeException('Missing or invalid policy field: '.$key);
        }
        $result['{{'.$key.'}}']=trim($value);
    }
    return $result;
}
