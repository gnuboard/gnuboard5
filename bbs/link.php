<?php
include_once('./_common.php');
g5_require_board_read($board, $write);

$html_title = '링크';

if (isset($write['wr_subject']) && $write['wr_subject']) {
    $html_title .= ' &gt; '.conv_subject($write['wr_subject'], 255);
}

// 링크 번호는 1부터 G5_LINK_COUNT까지의 정수만 받는다. 배열·문자열·범위 밖 값은 링크 이름(wr_link{번호})을 만들기 전에 거부한다.
$no = (isset($_REQUEST['no']) && is_string($_REQUEST['no']) && preg_match('/^[1-9][0-9]*\z/', $_REQUEST['no'])) ? (int) $_REQUEST['no'] : 0;

if (!($bo_table && $wr_id && $no >= 1 && $no <= G5_LINK_COUNT))
    alert_close('값이 제대로 넘어오지 않았습니다.');

if (!(isset($write['wr_link'.$no]) && $write['wr_link'.$no]))
    alert_close('링크가 없습니다.');

$ss_name = 'ss_link_'.$bo_table.'_'.$wr_id.'_'.$no;
if (empty($_SESSION[$ss_name]))
{
    $sql = " update {$g5['write_prefix']}{$bo_table} set wr_link{$no}_hit = wr_link{$no}_hit + 1 where wr_id = '{$wr_id}' ";
    sql_query($sql);

    set_session($ss_name, true);
}

goto_url(set_http($write['wr_link'.$no]));