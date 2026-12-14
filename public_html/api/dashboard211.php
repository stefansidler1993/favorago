<?php
declare(strict_types=1);

/**
 * The dashboard only reads data. All days follow the Swiss calendar, regardless
 * of the database server's time zone. Both windows include their first date.
 */
function dashboardCalendar211(int $period,int $now):array {
    if (!in_array($period,[7,30,90],true)) $period=30;
    $tz=new DateTimeZone('Europe/Zurich');
    $today=(new DateTimeImmutable('@'.intdiv($now,1000)))->setTimezone($tz)->setTime(0,0);
    $current=$today->modify('-'.($period-1).' days');
    $previous=$current->modify('-'.$period.' days');

    // Generate the (at most two) DST boundaries in PHP. No MySQL timezone
    // tables or server-wide timezone settings are required on shared hosting.
    $changes=$tz->getTransitions($previous->getTimestamp(),intdiv($now,1000)+1);
    $offset=(int)$changes[0]['offset']*1000;
    $firstDay=intdiv($previous->getTimestamp()*1000+$offset,86400000);
    foreach (array_slice($changes,1) as $change) {
        $at=(int)$change['ts']*1000;
        $newOffset=(int)$change['offset']*1000;
        $offset="(CASE WHEN fg211_ms >= $at THEN $newOffset ELSE $offset END)";
    }
    return [
        'period'=>$period,'now'=>$now,'start'=>$previous->getTimestamp()*1000,
        'current'=>$current->getTimestamp()*1000,'firstDay'=>$firstDay,
        // Integer division avoids rounding the final milliseconds before midnight.
        'bucket'=>"(fg211_ms + $offset) DIV 86400000"
    ];
}

/** Only pre-defined column/table expressions are accepted from this file. */
function dashboardSeries211(array $calendar,string $source,string $stamp,string $where,string $value='1'):array {
    $sql="SELECT {$calendar['bucket']} AS fg211_day,SUM(fg211_value) AS total
          FROM (SELECT $stamp AS fg211_ms,$value AS fg211_value FROM $source WHERE $where) AS fg211_rows
          WHERE fg211_ms BETWEEN ? AND ? GROUP BY fg211_day";
    $series=[];
    foreach (query($sql,[$calendar['start'],$calendar['now']])->fetchAll() as $row)
        $series[(int)$row['fg211_day']]=(int)$row['total'];
    return $series;
}

/** Explicit zeros are reserved for enabled metrics. No permissions means no numbers. */
function dashboardDays211(array $calendar,array $series):array {
    $days=[];
    if ($series) {
        for ($n=0;$n<2*$calendar['period'];$n++) {
            $key=$calendar['firstDay']+$n;
            $row=['date'=>gmdate('Y-m-d',$key*86400)];
            foreach ($series as $name=>$values) $row[$name]=$values[$key]??0;
            $days[]=$row;
        }
    }
    return [
        'period'=>$calendar['period'],
        'previous'=>array_slice($days,0,$calendar['period']),
        'daily'=>array_slice($days,$calendar['period'])
    ];
}

/**
 * Activity contains names and audit targets, so only owners may see it.
 * Section counts use the list filters in admin.php (including non-draft
 * bookings, separate damage claims and the provider approval flag).
 */
function dashboard211(array $user,bool $overview,int $period,int $now):array {
    $role=staffRole($user);
    $owner=$role==='owner';
    $allowed=$owner?[]:staffAreas210($user,$role);
    $can=static fn(string $section):bool=>$owner||in_array($section,$allowed,true);
    if ($overview&&!$can('overview')) throw new RuntimeException('forbidden');
    if (!$owner&&!$allowed) throw new RuntimeException('forbidden');

    $alerts=$counts=$activity=$statuses=$popular=$series=[];
    $calendar=$overview?dashboardCalendar211($period,$now):[];
    $published="COALESCE(JSON_UNQUOTE(JSON_EXTRACT(b.data,'$.submission_draft')),'false')<>'true'";

    if ($can('bookings')) {
        // Match the pending filter, not the broader historical pending counter.
        $alerts['pending']=0;
        if ($overview) {
            $counts['pending']=$counts['bookings']=0;
            $sql="SELECT b.status,COUNT(*) AS total,COUNT(u.id) AS visible_total
                  FROM bookings b LEFT JOIN users u ON u.id=b.customer
                  WHERE $published GROUP BY b.status ORDER BY b.status";
            foreach (query($sql)->fetchAll() as $row) {
                $total=(int)$row['total'];
                $statuses[]=['status'=>$row['status'],'total'=>$total];
                $counts['bookings']+=$total;
                if ($row['status']==='pending') $alerts['pending']=(int)$row['visible_total'];
                if (in_array($row['status'],['pending','offered','quote_pending','quote_sent','subscription_pending'],true))
                    $counts['pending']+=$total;
            }
            $series['bookings']=dashboardSeries211($calendar,'bookings b','b.created',$published);
            $confirmed="CAST(NULLIF(JSON_UNQUOTE(JSON_EXTRACT(b.data,'$.confirmed_at')),'null') AS SIGNED)";
            $series['completed']=dashboardSeries211($calendar,'bookings b',$confirmed,"b.status='completed' AND $published");
            $sql="SELECT b.service,COUNT(*) AS total FROM bookings b
                  WHERE b.created BETWEEN ? AND ? AND $published GROUP BY b.service
                  ORDER BY total DESC,b.service ASC LIMIT 5";
            foreach (query($sql,[$calendar['current'],$now])->fetchAll() as $row)
                $popular[]=['service'=>$row['service'],'total'=>(int)$row['total']];
        } else {
            $alerts['pending']=(int)query("SELECT COUNT(*) FROM bookings b JOIN users u ON u.id=b.customer
                WHERE b.status='pending' AND $published")->fetchColumn();
        }
    }
    if ($can('providers')) {
        $r=query("SELECT COUNT(*) AS total,SUM(CASE WHEN p.approved=0 THEN 1 ELSE 0 END) AS waiting
                  FROM profiles p JOIN users u ON u.id=p.id WHERE JSON_EXTRACT(p.data,'$.provider')=true")->fetch();
        $counts['providers']=(int)$r['total'];
        $alerts['approval']=$counts['approval']=(int)$r['waiting'];
    }
    if ($can('tickets')) {
        $open="JSON_UNQUOTE(JSON_EXTRACT(t.data,'$.status'))='open'";
        $standard="COALESCE(JSON_UNQUOTE(JSON_EXTRACT(t.data,'$.kind')),'')<>'damage'";
        $r=query("SELECT COUNT(*) AS total,
                  SUM(CASE WHEN $open THEN 1 ELSE 0 END) AS opened,
                  SUM(CASE WHEN $open AND $standard THEN 1 ELSE 0 END) AS fg211_standard
                  FROM tickets t JOIN users u ON u.id=t.owner")->fetch();
        $counts['tickets']=(int)$r['total'];
        $counts['openTickets']=(int)$r['opened'];
        $alerts['openTickets']=(int)$r['fg211_standard'];
        $alerts['damage']=$counts['openTickets']-$alerts['openTickets'];
    }
    if ($can('reviews')) {
        $alerts['reviews']=(int)query("SELECT COUNT(*) FROM bookings b JOIN users u ON u.id=b.customer
                  WHERE JSON_EXTRACT(b.data,'$.review.rating') IS NOT NULL
                  AND COALESCE(JSON_UNQUOTE(JSON_EXTRACT(b.data,'$.review.moderation.status')),'pending')='pending'")->fetchColumn();
    }
    if ($can('finance')) $alerts['pendingWithdrawals']=$counts['pendingWithdrawals']=pendingWithdrawalProviders();
    $response=['alerts'=>(object)$alerts,'asOf'=>$now];
    if (!$overview) return $response;

    if ($can('users')) {
        $counts['users']=(int)query('SELECT COUNT(*) FROM users')->fetchColumn();
        $series['users']=dashboardSeries211($calendar,'users','created','1=1');
    }
    if ($can('payments')) {
        $counts['paid']=(int)query("SELECT COALESCE(SUM(amount),0) FROM payments WHERE status='paid'")->fetchColumn();
        $counts['settled']=(int)query('SELECT COALESCE(SUM(amount),0) FROM manual_settlements')->fetchColumn();
        // Match the existing paid total. A package has one row per booking,
        // each with its allocated amount rather than the entire invoice.
        $source='payments p';
        $stamp='p.created';
        if (featuresReady()) {
            $source.=' LEFT JOIN financial_records f ON f.booking=p.booking';
            $seconds="CAST(NULLIF(JSON_UNQUOTE(JSON_EXTRACT(f.data,'$.payment_summary.created')),'null') AS SIGNED)";
            $stamp="COALESCE(NULLIF($seconds,0)*1000,p.created)";
        }
        try {
            $series['paid']=dashboardSeries211($calendar,$source,$stamp,"p.status='paid'",'p.amount');
        } catch (PDOException $e) {
            // Some older installations have a service catalogue but no financial records table.
            if ($source==='payments p'||$e->getCode()!=='42S02') throw $e;
            $series['paid']=dashboardSeries211($calendar,'payments p','p.created',"p.status='paid'",'p.amount');
        }
    }
    if ($can('audit')) {
        $activity=query('SELECT a.id,a.actor,a.action,a.target,a.created,u.name AS actor_name
                         FROM admin_audit a JOIN users u ON u.id=a.actor ORDER BY a.created DESC,a.id DESC LIMIT 12')->fetchAll();
    }
    return $response+dashboardDays211($calendar,$series)+[
        'counts'=>(object)$counts,'statuses'=>$statuses,'activity'=>$activity,'popular'=>$popular
    ];
}
