<?php
namespace Services;
use Core\Database as DB;
class Statistics {
    public function get(array $q): array {
        $days=in_array((string)($q['days']??'30'),['7','30','90','0'],true)?(int)($q['days']??30):30;
        $scope=in_array(($q['scope']??'all'),['all','active','approved'],true)?($q['scope']??'all'):'all';
        $since=$days?date('Y-m-d',strtotime('-'.($days-1).' days')):'1970-01-01';
        $until=date('Y-m-d',strtotime('tomorrow'));
        $condition=match($scope){'approved'=>"r.status='APPROVED'",'active'=>"r.status IN ('PENDING','APPROVED')",default=>'1=1'};
        $where="r.created_at>=? AND r.created_at<? AND $condition"; $args=[$since,$until];
        // One consistent snapshot and one scope for all metrics and charts.
        return DB::transaction(function()use($days,$scope,$since,$until,$where,$args){
            $reports=DB::all("SELECT r.status,COUNT(*) count FROM incident_reports r WHERE $where GROUP BY r.status",$args);
            $incidents=DB::all("SELECT i.status,COUNT(*) count FROM incidents i JOIN incident_reports r ON r.id=i.report_id WHERE $where GROUP BY i.status",$args);
            $result=['reports'=>$reports,'incidents'=>$incidents];
            foreach(['buildings'=>'building_id','categories'=>'category_id'] as $table=>$column) {
                $result[$table]=DB::all("SELECT x.id,x.name,COUNT(r.id) count FROM $table x LEFT JOIN incident_reports r ON r.$column=x.id AND $where WHERE x.is_active=1 OR r.id IS NOT NULL GROUP BY x.id,x.name ORDER BY count DESC,x.name",$args);
            }
            $result['locations']=DB::all("SELECT l.id,CONCAT(b.name,' · ',l.name) name,COUNT(*) count FROM incident_reports r JOIN locations l ON l.id=r.location_id JOIN buildings b ON b.id=r.building_id WHERE $where GROUP BY l.id,l.name,b.name ORDER BY count DESC,l.id LIMIT 10",$args);
            $result['urgencies']=DB::all("SELECT COALESCE(r.urgency,'UNSET') name,COUNT(*) count FROM incident_reports r WHERE $where GROUP BY r.urgency ORDER BY r.urgency IS NULL,r.urgency",$args);
            $bucket=$days===0?"DATE_FORMAT(r.created_at,'%Y-%m-01')":($days===90?"DATE_SUB(DATE(r.created_at),INTERVAL WEEKDAY(r.created_at) DAY)":"DATE(r.created_at)");
            $raw=DB::all("SELECT $bucket day,COUNT(*) total,SUM(r.status='APPROVED') approved,SUM(r.status='REJECTED') rejected,SUM(r.status='PENDING') pending,SUM(r.status='CANCELLED') cancelled FROM incident_reports r WHERE $where GROUP BY day ORDER BY day",$args);
            $map=array_column($raw,null,'day'); $start=new \DateTimeImmutable($days?$since:($raw[0]['day']??date('Y-m-01')));
            if($days===90)$start=$start->modify('monday this week');
            $trend=[];$step=$days===0?'+1 month':($days===90?'+1 week':'+1 day');
            for($day=$start;$day<new \DateTimeImmutable($until);$day=$day->modify($step)) {
                $key=$day->format('Y-m-d'); $row=$map[$key]??['day'=>$key,'total'=>0,'approved'=>0,'rejected'=>0,'pending'=>0,'cancelled'=>0];
                $row['from']=max($since,$key);$row['to']=min($until,$day->modify($step)->format('Y-m-d'));$trend[]=$row;
            }
            $result['trend']=$trend;
            $result['filters']=['days'=>$days,'scope'=>$scope,'from'=>$days?$since:$start->format('Y-m-d'),'to'=>$until,'bucket'=>$days===0?'month':($days===90?'week':'day')];
            return $result;
        });
    }
}
