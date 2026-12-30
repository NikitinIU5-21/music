<?php
declare(strict_types=1);
namespace MyVocalDiary;

use SharedPlatform\Auth\ProfileService;

final class ProfileContactChange
{
    public function __construct(private ProfileService $profiles){}
    /** Internal boundary: invoke only after authenticated, session-bound proof and reauthentication. */
    public function finalize(string $subject,string $channel,string $contact):bool
    {
        if(!in_array($channel,['email','phone'],true))throw new \InvalidArgumentException('Invalid channel');
        $old=$this->profiles->listContacts($subject);
        $id=$this->profiles->setContact($subject,$channel,$contact,false);
        if($id===null)return false;
        if(!$this->profiles->markContactVerified($subject,$id,['verificationAuthorized'=>true]))return false;
        $verified=$this->profiles->getVerifiedContact($channel,$contact);
        if(($verified['subjectId']??null)!==$subject||($verified['contactId']??null)!==$id)return false;
        // Never remove the previous contact until the replacement is verified.
        if($this->profiles->setContact($subject,$channel,$contact,true)!==$id)return false;
        foreach($old as $row){
            if($row['channel']===$channel&&$row['contactId']!==$id){
                if(!$this->profiles->deleteContact($subject,$row['contactId']))return false;
            }
        }
        return true;
    }
}
