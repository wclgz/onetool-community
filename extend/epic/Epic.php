<?php
namespace epic;
use GuzzleHttp\Client;

class Epic {

    /**
     * 获取本周免费游戏（标准化输出）
     */
    public function getWeeklyFreeGames() {
        $url = 'https://store-site-backend-static.ak.epicgames.com/freeGamesPromotions?locale=zh-CN&country=CN&allowCountries=CN';
        $result = $this->curl('GET', $url, array());
        $data = json_decode($result, true);
        $elements = $data['data']['Catalog']['searchStore']['elements'];
        $games = array();
        foreach ($elements as $v) {
            if (empty($v['promotions']) && empty($v['promotions']['promotionalOffers'])) {
                continue;
            }
            $offers = $v['promotions']['promotionalOffers'];
            $now = time();
            $leftDay = 0;
            foreach ($offers as $offer) {
                foreach ($offer['promotionalOffers'] as $po) {
                    $start = strtotime($po['startDate']);
                    $end = strtotime($po['endDate']);
                    if ($now >= $start && $now <= $end) {
                        $leftDay = (int)ceil(($end - $now) / 86400);
                        break 2;
                    }
                }
            }
            if ($leftDay <= 0) {
                continue;
            }
            $image = '';
            foreach ($v['keyImages'] as $img) {
                if (in_array($img['type'], array('DieselStoreFrontWide', 'OfferImageWide', 'DieselGameBoxWide'))) {
                    $image = $img['url'];
                    break;
                }
            }
            if (!$image && !empty($v['keyImages'])) {
                $image = $v['keyImages'][0]['url'];
            }
            $games[] = array(
                'title' => $v['title'],
                'description' => $v['description'],
                'image' => $image,
                'productUrl' => 'https://store.epicgames.com/zh-CN/p/' . $v['productSlug'],
                'originalPrice' => isset($v['price']['totalPrice']['fmtPrice']['originalPrice']) ? $v['price']['totalPrice']['fmtPrice']['originalPrice'] : '0',
                'leftDay' => $leftDay,
            );
        }
        return $games;
    }


    /**
     * Guzzle HTTP 请求封装
     */
    public function curl(string $method='', string $url='', array $params=[], string $cookie=null, array $headers=[], array $json=[]) {
        $client = new Client(array('timeout' => 30, 'verify' => false));
        $response = $client->request($method, $url, array(
            'query' => $params,
            'headers' => $headers,
            'json' => $json,
        ));
        return $response->getBody()->getContents();
    }
}
