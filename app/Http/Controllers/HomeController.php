<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\Seo;
use App\Models\WordstatPhrase;
use App\Models\WordstatPhraseStat;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\DB;
//use Stevebauman\Location\Facades\Location;
use App\Helpers\Telegram;
use DateTime; 

class HomeController extends Controller
{
    public function index()
    {
      // нужно взять только топовые, топ10
      //$trends = WordstatPhrase::limit(20)->get();
      //$trends = WordstatPhraseStat::distinct('phrase_id')->orderByDesc('value')->with('phrase')->limit(10)->get();
      $trends = WordstatPhrase::where('show_in_popular', true)
      ->withMax('stats', 'value')
      ->orderByDesc('stats_max_value') 
      ->limit(10)
      ->get();
      //dd($trends);
      return view('home', compact('trends'));
    }

    function analyze(Request $req) {
      if(session()->has("guest_request_limit_analyze")) {
         return redirect()->route('home', ['limit' => 1]);
      }
      //dd(session()->has("guest_request_limit_analyze"));
      /*if(session()->has("guest_analyze_requests") && intval(session()->get("guest_analyze_requests")) >= 3) {
         return redirect()->route('home', ['limit' => 1]);
      }*/

      $req->validate([
        'keyword' => 'required|min:2|max:30'
      ]);

      //dd($req->keyword);
      $keyword = $req->keyword;
      $key = WordstatPhrase::where('phrase', $keyword)->get()->firstWhere('phrase', $keyword);
      // пока редиректим, позже можно обновлять стату динамики
      if($key) {
        return redirect()->route('key', $key->keyRouteParameters());
      }

      $key = DB::transaction(function () use ($keyword) {
        $phrase = WordstatPhrase::create(['phrase' => $keyword, 'slug' => translit($keyword)]);
        // захватываем больше месяцев
        $fromDate = (new DateTime())->modify('-500 days');
        $fromDate->setDate($fromDate->format('Y'), $fromDate->format('m'), 1);
        $fromDate->setTime(12, 34, 56);
        $fromDate = $fromDate->format('Y-m-d\TH:i:sP');
        //dd($fromDate);
        //$fromDate = (new DateTime())->modify('-500 days');
        //$fromDate->setDate($fromDate->format('Y'), $fromDate->format('m'), 1); // первый день месяца
        //$fromDate->setTime(0, 0, 0); // начало суток
        //dd($fromDate);

        $req = Http::wordstatAPI()->post("/dynamics", [
          'phrase' => $keyword,
          'period' => 'PERIOD_MONTHLY',
          // ровно год назад
          'fromDate' => $fromDate,
          'folderId' => 'b1g1gli0dfev7nrvm0bs',
          //'toDate' => date('Y-m-d'),
          // пока без regions, devices
        ]);

        $body = json_decode($req->body());
        //dd($body);
        // тут конечно нужны проверки чтобы не добавлять повторные записи если уже есть + сразу вычисление процента изменения
        foreach($body->results as $idx => $d) {
          $stat = WordstatPhraseStat::where(['phrase_id' => $phrase->id,'date' => $d->date,'type' => 'monthly'])->first();
          if($stat) continue;
          WordstatPhraseStat::create([
            'phrase_id' => $phrase->id,
            'date' => $d->date,
            'value' => $d->count,
            'type' => 'monthly',
            //'percent_change' => $idx === 0 ? null : round((($d->count - $body->dynamics[$idx-1]->count) / ($body->dynamics[$idx-1]->count)) * 100)
            'percent_change' => $idx === 0 ? null : calcPercentChange($d, $body->results[$idx-1])
          ]);
        }
        if (auth()->guest()) {
          if(!session()->has("guest_analyze_requests")) session()->put("guest_analyze_requests", 1);
          else {
            session()->put("guest_analyze_requests", intval(session()->get("guest_analyze_requests")) + 1);
            if(intval(session()->get("guest_analyze_requests")) > 2) session()->put("guest_request_limit_analyze", true);
          }
          //session()->put("guest_request_limit_analyze", true);
        }
        return $phrase;
      });

      return redirect()->route('key', $key->keyRouteParameters());
    }

    function devices(Request $req) {
      $slug = $req->slug;
      $key = WordstatPhrase::resolveSlug($slug, $req->query('id'));
      if(!$key) abort(404);
      $key->load('stat');
      if($key->stat && $key->stat->desktop) {
         return redirect()->route('key', $key->keyRouteParameters());
      }
      // тут уходит 3 запроса чтобы собрать все данные
      \App\Jobs\FetchDevicesData::dispatch($key);
      return redirect()->route('key', $key->keyRouteParameters())->with('msg', 'Данные по устройствам скоро отобразятся. Обновите страницу через 5-10 секунд.');


      /*$fromDate = date('Y-m-d', time() - 86400 * 365);
      $fromDate = preg_replace("/[0-9]{2}$/", "01", $fromDate);
      dd($key->stat->date);*/

      foreach(['desktop', 'tablet', 'phone'] as $device) {
        $req = Http::wordstatAPI()->post("/dynamics", [
        'phrase' => $key->phrase,
        'period' => 'monthly',
        //'fromDate' => $fromDate,
        'fromDate' => $key->stat->date,
        'devices' => [$device]
        ]);

        $body = json_decode($req->body());

        foreach($body->dynamics as $d) {
          $stat = WordstatPhraseStat::where(['phrase_id' => $key->id, 'date' => $d->date])->first();
          if(!$stat) continue;
          $stat->update([$device => $d->count]);
        }
        //dump($device);
      }

    }

    
}
