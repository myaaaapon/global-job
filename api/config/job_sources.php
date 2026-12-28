<?php

return [

    /**
     * 種別ごとに、接続を許可するホスト。ここにない host には接続しない。
     * 取得元の設定を書き換えても任意の URL を呼べないように、env() では変えられないようにする。
     */
    'allowed_hosts' => [
        'greenhouse' => ['boards-api.greenhouse.io'],
        'lever' => ['api.lever.co'],
    ],

    /**
     * 取得元。name は sites テーブルの行と対応させるため、変えると別の取得元になる。
     * type は allowed_hosts のキーから選ぶ。greenhouse の本文は、URL に content=true を付けないと返らない。
     * Lever Demo は、Lever が API の確認用に公開しているサイトである。
     */
    'sources' => [
        [
            'name' => 'Lever Demo',
            'type' => 'lever',
            'endpoint' => 'https://api.lever.co/v0/postings/leverdemo?mode=json',
            'home_url' => 'https://jobs.lever.co/leverdemo',
        ],
    ],

];
