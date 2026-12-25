<?php
declare(strict_types=1);
namespace MyVocalDiary;

final class RegistrationConsent
{
    /** Documents are supplied by trusted server configuration, never the client. */
    public static function validate(array $input,array $documents):array
    {
        $accepted=[];
        foreach(['terms','personal_data_consent'] as $type){
            $doc=$documents[$type]??null;
            if(!is_array($doc)||!is_string($doc['version']??null)||!preg_match('/\A[a-zA-Z0-9._-]{1,64}\z/D',$doc['version'])||
                !is_string($doc['digest']??null)||!preg_match('/\A[a-f0-9]{64}\z/D',$doc['digest']))
                throw new \RuntimeException('Legal documents are not configured');
            $choice=$input[$type]??null;
            if(!is_array($choice)||($choice['accepted']??null)!==true||($choice['version']??null)!==$doc['version'])
                throw new \InvalidArgumentException('Explicit acceptance of current documents required');
            $accepted[$type]=['version'=>$doc['version'],'digest'=>$doc['digest']];
        }
        return $accepted;
    }
}
