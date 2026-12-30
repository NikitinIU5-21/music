<?php
declare(strict_types=1);
namespace MyVocalDiary;

/** Dedicated registration sender. Secrets are private configuration, never logged. */
final class RegistrationEmailDelivery
{
    private const HOST='server94.hosting.reg.ru';
    private const SENDER='no-reply@myvocaldiary.ru';
    public function __construct(private string $origin,private string $password)
    {
        if(!preg_match('~\Ahttps://[a-zA-Z0-9.-]+(?::[0-9]{1,5})?\z~D',$origin)||$password==='')
            throw new \InvalidArgumentException('Registration SMTP not configured');
    }
    public static function link(string $origin,array $message):string
    {
        if(!preg_match('~\Ahttps://[a-zA-Z0-9.-]+(?::[0-9]{1,5})?\z~D',$origin)||
            !preg_match('/\A[a-f0-9]{8}-[a-f0-9]{4}-4[a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}\z/D',$message['claimId']??'')||
            !preg_match('/\A[a-f0-9]{64}\z/D',$message['credential']??'')||
            !preg_match('/\A[a-f0-9]{64}\z/D',$message['code']??''))
            throw new \InvalidArgumentException('Invalid registration link');
        return $origin.'/#verify-email='.$message['claimId'].'.'.$message['credential'].'.'.$message['code'];
    }
    public function sendProfileLink(string $to,string $proof):bool
    {
        if(!preg_match('/\A[a-f0-9]{64}\z/D',$proof))return false;
        return $this->send($to,$this->origin.'/#verify-profile-email='.$proof,true);
    }
    public function __invoke(array $message):bool
    {
        $to=$message['destination']??'';
        if(($message['channel']??null)!=='email'||($message['ttlSeconds']??null)!==86400||
            !is_string($to)||!filter_var($to,FILTER_VALIDATE_EMAIL)||preg_match('/[\r\n]/',$to))return false;
        return $this->send($to,self::link($this->origin,$message),false);
    }
    private function send(string $to,string $url,bool $profile):bool
    {
        if(!filter_var($to,FILTER_VALIDATE_EMAIL)||preg_match('/[\r\n]/',$to))return false;
        $context=stream_context_create(['ssl'=>['verify_peer'=>true,'verify_peer_name'=>true,'peer_name'=>self::HOST,'allow_self_signed'=>false]]);
        $socket=@stream_socket_client('tls://'.self::HOST.':465',$errno,$error,8,STREAM_CLIENT_CONNECT,$context);
        if($socket===false)return false;
        stream_set_timeout($socket,8);
        try{
            $this->expect($socket,[220]);
            $this->command($socket,'EHLO myvocaldiary.ru',[250]);
            $this->command($socket,'AUTH LOGIN',[334]);
            $this->command($socket,base64_encode(self::SENDER),[334]);
            $this->command($socket,base64_encode($this->password),[235]);
            $this->command($socket,'MAIL FROM:<'.self::SENDER.'>',[250]);
            $this->command($socket,'RCPT TO:<'.$to.'>',[250,251]);
            $this->command($socket,'DATA',[354]);
            $body=$profile ? "Подтвердите адрес почты MyVocalDiary:\r\n".$url."\r\nСсылка действует 10 минут. Если вы не запрашивали подтверждение, проигнорируйте письмо.\r\n" : "Здравствуйте!\r\n\r\nПодтвердите аккаунт MyVocalDiary по ссылке:\r\n".$url.
                "\r\n\r\nСсылка действует 24 часа. Если вы не регистрировались, проигнорируйте письмо.\r\n";
            $headers=['From: MyVocalDiary <'.self::SENDER.'>','To: <'.$to.'>',
                'Subject: =?UTF-8?B?'.base64_encode($profile?'Подтвердите адрес MyVocalDiary':'Подтвердите аккаунт MyVocalDiary').'?=',
                'Date: '.gmdate('D, d M Y H:i:s').' +0000','Message-ID: <'.bin2hex(random_bytes(16)).'@myvocaldiary.ru>',
                'MIME-Version: 1.0','Content-Type: text/plain; charset=UTF-8','Content-Transfer-Encoding: base64'];
            $this->write($socket,implode("\r\n",$headers)."\r\n\r\n".chunk_split(base64_encode($body),76,"\r\n").".\r\n");
            $this->expect($socket,[250]);
            return true;
        }catch(\Throwable){return false;}
        finally{fclose($socket);}
    }
    private function write($socket,string $data):void
    {
        while($data!==''){
            $n=@fwrite($socket,$data);
            if($n===false||$n===0)throw new \RuntimeException('SMTP write failed');
            $data=substr($data,$n);
        }
    }
    private function expect($socket,array $allowed):void
    {
        for($i=0;$i<100;$i++){
            $line=@fgets($socket,1024);
            if($line===false||!preg_match('/\A([0-9]{3})([ -])/',$line,$m)||!in_array((int)$m[1],$allowed,true))
                throw new \RuntimeException('SMTP response rejected');
            if($m[2]===' ')return;
        }
        throw new \RuntimeException('SMTP response too long');
    }
    private function command($socket,string $line,array $allowed):void
    {
        $this->write($socket,$line."\r\n");
        $this->expect($socket,$allowed);
    }
}
