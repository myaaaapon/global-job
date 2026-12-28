<?php

namespace App\Console\Commands;

use App\Domain\Entities\Category;
use Illuminate\Console\Command;
use App\Domain\Entities\Job;
use App\Domain\Entities\Item;
use App\Domain\Entities\Company;
use App\Domain\Entities\ContractType;
use App\Domain\Entities\Tag;
use App\Domain\Entities\ItemTag;
use App\Domain\Entities\Remote;
use App\Domain\Entities\Country;
use Orhanerday\OpenAi\OpenAi;

/**
 * 翻訳ジョブを実行するクラス
 */
class TranslateJobs extends Command
{
    /**
     * コンソールコマンドのシグネチャ
     *
     * @var string
     */
    protected $signature = 'batch:translate';

    /**
     * コンソールコマンドの説明
     *
     * @var string
     */
    protected $description = '未処理のジョブをChatGPTを使用して翻訳し、itemsテーブルに保存します。';

    /**
     * コマンドの実行
     *
     * @return void
     */
    public function handle(): void
    {
        $this->info('翻訳を開始します。');

        $open_ai_key = env('OPENAI_API_KEY');
        $open_ai = new OpenAi($open_ai_key);

        // 未翻訳のJobデータを取得
        $untranslatedJobs = Job::whereNull('translated_at')->get();

        foreach ($untranslatedJobs as $job) {

            $requested_sentences = $job->content . <<<'EOD'
                ---
                Please extract the following information from the above article and summarize it in JSON format in Japanese.
                If not found, return null value.
                ---
                title (Job title)
                body (Job description)
                company_name (Client company name, should remain in English)
                company_country_name (Client's country name)
                company_address (Client's address)
                price_monthly (Compensation amount/Converted into Japanese yen./return number only)
                price_yearly（number only）
                price_other（string ok）
                category_name (Occupation)
                contract_type_name (Contract type, such as commission)
                remote_name (Whether it's remote work, like once a week remote work)
                published_at (Job posting date)
                image_url (Image path if available)
                tag (Skill Name Array/ Array containing the name)
            EOD;

            // ChatGPTで翻訳
            $response = $open_ai->chat([
                'model' => 'gpt-3.5-turbo',
                'messages' => [
                    [
                        "role" => "system",
                        "content" => "Please translate into Japanese and reply in Json key/value format. (body key)"
                    ],
                    [
                        "role" => "user",
                        "content" => $requested_sentences,
                    ],
                ],
                'temperature' => 1.0,
                'max_tokens' => 800,
                'frequency_penalty' => 0,
                'presence_penalty' => 0,
             ]);

            $responseData = json_decode($response, true);
            if (!isset($responseData['choices']) && is_array($responseData['choices']) && count($responseData['choices']) > 0) {
                exit;
            }
            // 翻訳結果を取得
            $translatedText = $responseData['choices'][0]['message']['content'];

            $item = Item::where('id', $job->id)->first();
            if ($item) {
                $translatedData = json_decode($translatedText, true);

                $item->title = $translatedData['title'] ?? null;
                $item->body = $translatedData['body'] ?? null;
                $item->price_monthly = $translatedData['price_monthly'] ?? null;
                $item->price_yearly = $translatedData['price_yearly'] ?? null;
                $item->price_other = $translatedData['price_other'] ?? null;
                $item->published_at = $translatedData['published_at'] ?? null;
                $item->image_url = $translatedData['image_url'] ?? null;

                $companyName = $translatedData['company_name'] ?? null;
                $companyAddress = $translatedData['company_address'] ?? null;
                if (!empty($companyName)) {
                    $company = Company::where('name', $companyName)->first();
                    if (!$company) {
                        $company = new Company();
                        $company->name = $companyName;
                        $company->address = $companyAddress;
                        $company->save();
                    }
                    $item->company_id = $company->id;

                    $companyCountryName = $translatedData['company_country_name'] ?? null;
                    if (!empty($companyCountryName)) {
                        $country = Country::where('name', $companyCountryName)->first();
                        if (!$country) {
                            $country = new Country();
                            $country->name = $companyCountryName;
                            $country->save();
                        }
                        $company->country_id = $country->id;
                        $company->save();
                    }
                }

                $categoryName = $translatedData['category_name'] ?? null;
                if (!empty($categoryName)) {
                    $category = Category::where('name', $categoryName)->first();
                    if (!$category) {
                        $category = new Category();
                        $category->name = $categoryName;
                        $category->save();
                    }
                    $item->category_id = $category->id;
                }

                $contractTypeName = $translatedData['contract_type_name'] ?? null;
                if (!empty($contractTypeName)) {
                    $contract_type = ContractType::where('name', $contractTypeName)->first();
                    if (!$contract_type) {
                        $contract_type = new ContractType();
                        $contract_type->name = $contractTypeName;
                        $contract_type->save();
                    }
                    $item->contract_type_id = $contract_type->id;
                }

                $remoteName = $translatedData['remote_name'] ?? null;
                if (!empty($remoteName)) {
                    $remote = Remote::where('name', $remoteName)->first();
                    if (!$remote) {
                        $remote = new Remote();
                        $remote->name = $remoteName;
                        $remote->save();
                    }
                    $item->remote_id = $remote->id;
                }

                $tagsData = $translatedData['tag'] ?? [];
                $tagNames = [];
                foreach ($tagsData as $tagName) {
                    if (isset($tagName) && !empty($tagName)) {
                        $tagNames[] = $tagName;
                    }
                }

                $tagIds = [];
                foreach ($tagNames as $tagName) {
                    if (!empty($tagName)) {
                        $tag = Tag::where('name', $tagName)->first();
                        if (!$tag) {
                            $tag = new Tag();
                            $tag->name = $tagName;
                            $tag->save();
                        }
                        $tagIds[] = $tag->id;
                    }
                }

                foreach ($tagIds as $tagId) {
                    ItemTag::create([
                        'item_id' => $item->id,
                        'tag_id' => $tagId,
                    ]);
                }

                $item->save();
            }

            $job->translated_at = now();
            $job->save();

            break;
        }

        $this->info('翻訳が完了しました。');
    }
}
