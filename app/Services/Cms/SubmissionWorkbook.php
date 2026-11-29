<?php
namespace App\Services\Cms;
class SubmissionWorkbook {
    public function create(iterable $rows):string {
        abort_unless(class_exists(\ZipArchive::class),503,'Excel export requires the PHP zip extension.');
        $path=tempnam(sys_get_temp_dir(),'cms-xlsx-');$sheet=tempnam(sys_get_temp_dir(),'cms-sheet-');
        try {
            $out=fopen($sheet,'wb');fwrite($out,'<?xml version="1.0" encoding="UTF-8"?><worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetData>');
            $i=0;
            foreach($rows as $row){
                if(++$i>1048576)abort(422,'Too many rows. Narrow your export filters.');
                fwrite($out,'<row r="'.$i.'">');
                foreach(array_values($row) as $j=>$v){
                    $v=is_array($v)?json_encode($v,JSON_UNESCAPED_UNICODE): (is_bool($v)?($v?'Yes':'No'):(string)$v);
                    $v=preg_replace('/[^\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]/u','',$v)??'';
                    $v=mb_substr($v,0,32767);
                    fwrite($out,'<c r="'.chr(65+$j).$i.'" t="inlineStr"><is><t xml:space="preserve">'.htmlspecialchars($v,ENT_XML1|ENT_QUOTES,'UTF-8').'</t></is></c>');
                }
                fwrite($out,'</row>');
            }
            fwrite($out,'</sheetData></worksheet>');fclose($out);
            $zip=new \ZipArchive();if($zip->open($path,\ZipArchive::CREATE|\ZipArchive::OVERWRITE)!==true)throw new \RuntimeException('Cannot create workbook.');
            $zip->addFromString('[Content_Types].xml','<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/></Types>');
            $zip->addFromString('_rels/.rels','<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>');
            $zip->addFromString('xl/workbook.xml','<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets><sheet name="Submissions" sheetId="1" r:id="rId1"/></sheets></workbook>');
            $zip->addFromString('xl/_rels/workbook.xml.rels','<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/></Relationships>');
            $zip->addFile($sheet,'xl/worksheets/sheet1.xml');if(!$zip->close())throw new \RuntimeException('Cannot finalize workbook.');
            return $path;
        }catch(\Throwable $e){@unlink($path);throw $e;}finally{if(isset($out)&&is_resource($out))fclose($out);@unlink($sheet);}
    }
}
