<?php
// Synthetic 64x64 TIFF. No participant data, no Laravel bootstrap or database access.
require __DIR__.'/../app/Services/ExtendedRaster.php';
$binary=$argv[1]??'/usr/bin/magick';
$fixture=base64_decode('SUkqAC4AAAB4nO3CMREAAAwDofdvurWRAY66VFVVVVVVVVVVVVXV7Q+iUvDiAAoAAAEDAAEAAABAAAAAAQEDAAEAAABAAAAAAgEDAAMAAACsAAAAAwEDAAEAAAAIAAAABgEDAAEAAAACAAAAEQEEAAEAAAAIAAAAFQEDAAEAAAADAAAAFgEDAAEAAABAAAAAFwEEAAEAAAAlAAAAHAEDAAEAAAABAAAAAAAAAAgACAAIAA==',true);
$png=App\Services\ExtendedRaster::png($fixture,$binary,__DIR__.'/image-policy');
$size=getimagesizefromstring($png);
if($size[0]!==64||$size[1]!==64||$size[2]!==IMAGETYPE_PNG)throw new RuntimeException('TIFF smoke check failed.');
foreach(["II\x2a\x00bad data",'<svg xmlns="http://www.w3.org/2000/svg"/>'] as $invalid){
    try{App\Services\ExtendedRaster::png($invalid,$binary,__DIR__.'/image-policy');throw new RuntimeException('Invalid image accepted.');}catch(InvalidArgumentException){}
}
echo "TIFF conversion and invalid image rejection passed.\n";
