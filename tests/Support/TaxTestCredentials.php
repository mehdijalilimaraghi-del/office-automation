<?php
namespace Tests\Support;
trait TaxTestCredentials {
 private function syntheticTaxCredentials():array {
  $file=tempnam(sys_get_temp_dir(),'tax-test-');file_put_contents($file,"[req]\ndistinguished_name=dn\n[dn]\n");
  try{$options=['config'=>$file,'private_key_bits'=>2048,'private_key_type'=>OPENSSL_KEYTYPE_RSA,'digest_alg'=>'sha256'];$key=openssl_pkey_new($options);$csr=openssl_csr_new(['commonName'=>'Synthetic local tests only'],$key,$options);$cert=openssl_csr_sign($csr,null,$key,1,$options);openssl_x509_export($cert,$certificate);openssl_pkey_export($key,$private,'test-password',$options);return ['certificate_pem'=>$certificate,'private_key'=>$private,'key_password'=>'test-password'];}finally{unlink($file);}
 }
}
