<?php
function csvSafe($value){
    $value = (string)($value ?? '');

    if($value !== '' && preg_match('/^[=+\-@\t\r]/', $value)){
        return "'" . $value;
    }

    return $value;
}
function exportCsv(string $filename, array $headers, array $rows):void{
    if(ob_get_level()){
        ob_end_clean();
    }

    $safeName = preg_replace('/[^A-Za-z0-9_\-]/','',$filename);
    $safeName .= '_' . date('Y-m-d-His') . '.csv';

    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="'. $safeName . '"');
    header('Pragma: no-cache');
    header('Expires: 0');

    $out = fopen('php://output','w');

    fwrite($out,"\xEF\xBB\xBF");
    fputcsv($out,array_map('csvSafe',$headers));

    foreach($rows as $row){
        fputcsv($out,array_map('csvSafe',array_values($row)));
    }

    fclose($out);
    exit;
}


?>