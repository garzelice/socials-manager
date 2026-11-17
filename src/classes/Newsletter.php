<?php

namespace Kirby\Garzelice;

use Kirby\Cms\Page;
use Kirby\Garzelice\Newsletter\Renderer;

/**
 * Turns a social media post into a listmonk campaign.
 *
 * The blocks of the post are rendered to markdown by the newsletter
 * renderer, and the markdown is the body of the campaign. listmonk renders
 * it into the HTML email clients display, so nothing here runs a compiler.
 *
 * Every list is a possible target. The lists are read from listmonk and
 * offered as a choice, none of them is configured – a hardcoded list would
 * send the newsletter to the wrong people one day.
 *
 * Every response of listmonk is wrapped in a top-level `data` key, which
 * `request()` unwraps. Requests are authenticated with HTTP Basic, where
 * the API user is the username and the token the password.
 */
class Newsletter
{
    public function __construct(
        protected Page $page,
        protected array $options = []
    ) {
        foreach (['url', 'token', 'fromEmail'] as $required) {
            if (empty($this->options[$required]) === true) {
                throw new \Exception(
                    'Missing listmonk option: garzelice.listmonk.' . $required
                );
            }
        }
    }

    /**
     * Every list that a campaign can be sent to
     *
     * Archived lists are left out: listmonk cannot send to them, so they
     * only clutter the choice.
     */
    public function lists(): array
    {
        $out   = $this->request('GET', '/api/lists?status=active&per_page=all');
        $lists = [];

        foreach (($out['results'] ?? []) as $list) {
            $id   = (int)($list['id'] ?? 0);
            $name = trim((string)($list['name'] ?? ''));

            if ($id <= 0 || $name === '') {
                continue;
            }

            $lists[] = [
                'id'          => $id,
                'name'        => $name,
                'description' => trim((string)($list['description'] ?? '')),
                'subscribers' => (int)($list['subscriber_count'] ?? 0),
            ];
        }

        return $lists;
    }

    /**
     * Renders the campaign for the given lists.
     *
     * When the `send` option is on, the delivery is started right away with
     * a `running` status – listmonk sends asynchronously, so a running
     * campaign is all this can report. By default the campaign stays a
     * draft, and it is reviewed and sent in listmonk.
     */
    public function send(array $listIds): array
    {
        $campaign = $this->createCampaign($listIds);
        $id       = (int)$campaign['id'];

        $send = $this->option('send', false) === true;

        if ($send === true) {
            $this->request('PUT', '/api/campaigns/' . $id . '/status', [
                'status' => 'running',
            ]);
        }

        return [
            'id'      => $id,
            'sent'    => $send,
            'url'     => $this->campaignUrl($id),
            'title'   => $this->title(),
            'subject' => $this->title(),
            'lists'   => $listIds,
        ];
    }

    /**
     * Sends the rendered email to a single address, so the newsletter can
     * be checked in a real inbox before the campaign goes out.
     *
     * listmonk only tests campaigns that exist, so a draft is created for
     * the moment and removed again. The address does not have to belong to
     * a subscriber.
     */
    public function test(string $email): array
    {
        if (filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            throw new \Exception($email . ' is not a valid email address');
        }

        $id = $this->withDraft(function (int $id, int $listId) use ($email): void {
            $this->request(
                'POST',
                '/api/campaigns/' . $id . '/test',
                $this->fields([$listId]) + [
                    'subscribers' => [$email],
                ]
            );
        });

        return [
            'email' => $email,
            'title' => $this->title(),
            'id'    => $id,
        ];
    }

    /**
     * The campaign as listmonk renders it, as html
     *
     * listmonk renders markdown with its own engine and wraps it in the
     * campaign template, so the preview has to come from listmonk to show
     * what the email will actually look like – a markdown rendering on
     * this server would be a different one.
     */
    public function preview(): array
    {
        $html = $this->withDraft(function (int $id): string {
            // the preview answers with the html itself, not as json
            return (string)$this->requestRaw(
                'GET',
                '/api/campaigns/' . $id . '/preview'
            );
        });

        return [
            'title' => $this->title(),
            'html'  => $html,
            'text'  => $this->markdown(),
        ];
    }

    /**
     * Runs a callback with a draft campaign that is removed again
     *
     * listmonk can neither test nor preview a campaign that does not
     * exist, and a campaign always needs a list. So a draft is created on
     * the first list – which only satisfies listmonk, nothing is ever sent
     * to it – and deleted afterwards.
     */
    protected function withDraft(callable $callback): mixed
    {
        $lists = $this->lists();

        if ($lists === []) {
            throw new \Exception(
                'listmonk has no active list, so no campaign can be created'
            );
        }

        $listId = (int)$lists[0]['id'];
        $id     = (int)$this->createCampaign([$listId])['id'];

        try {
            return $callback($id, $listId);
        } finally {
            // a draft that only existed for a preview or a test would
            // otherwise pile up in the campaign list
            try {
                $this->request('DELETE', '/api/campaigns/' . $id);
            } catch (\Throwable) {
                // a leftover draft is not worth failing over
            }
        }
    }

    /**
     * Creates the draft campaign of the post
     */
    public function createCampaign(array $listIds): array
    {
        $listIds = $this->validListIds($listIds);

        $campaign = $this->request(
            'POST',
            '/api/campaigns',
            $this->fields($listIds)
        );

        $id = (int)($campaign['id'] ?? 0);

        if ($id <= 0) {
            throw new \Exception('listmonk did not return a campaign');
        }

        return [
            'id'    => $id,
            'lists' => $listIds,
        ];
    }

    /**
     * The rendered email of the post, as markdown
     */
    public function markdown(): string
    {
        return $this->renderer()->page($this->page);
    }

    /**
     * The renderer for the content of this post
     *
     * The listmonk options are passed on, so the newsletter is rendered
     * for the public site and not for whatever host the Panel runs on.
     */
    public function renderer(): Renderer
    {
        return new Renderer($this->page->kirby(), $this->options);
    }

    /**
     * The editor page of a campaign, where the delivery can be watched
     *
     * `/admin` is listmonk's own path (`uriAdmin = "/admin"` in handlers.go,
     * not configurable) and just as much a part of the instance as the `/api`
     * the requests use – so it goes on top of the configured url.
     *
     * The tab-less form is the canonical one. Campaigns take a `:tab` of
     * `content`, `attribs` or `archive`, none of which is the editor itself.
     */
    public function campaignUrl(int $id): string
    {
        $base = rtrim((string)$this->option('url'), '/');

        return $base . '/admin/campaigns/' . $id;
    }

    /**
     * The subject of the campaign, which is the title of the post
     */
    public function title(): string
    {
        return (string)$this->page->title()->value();
    }

    /**
     * An option of this connection
     */
    public function option(string $key, mixed $default = null): mixed
    {
        return $this->options[$key] ?? $default;
    }

    /**
     * The campaign fields, as listmonk expects them for a create, an
     * update or a test
     */
    protected function fields(array $listIds): array
    {
        return [
            'name'         => $this->title(),
            'subject'      => $this->title(),
            'lists'        => $listIds,
            'type'         => 'regular',
            'messenger'    => 'email',
            'content_type' => 'markdown',
            'body'         => $this->markdown(),
            'from_email'   => $this->fromEmail(),
        ];
    }

    /**
     * The `From` header, with the name of the sender in front of the
     * address when one is configured
     */
    protected function fromEmail(): string
    {
        $email = (string)$this->option('fromEmail');
        $name  = trim((string)$this->option('fromName', ''));

        if ($name === '') {
            return $email;
        }

        // a name with a comma or quotes has to be quoted, or it breaks
        // the header
        if (preg_match('/[",\\\\]/', $name) === 1) {
            $name = '"' . addcslashes($name, '"\\') . '"';
        }

        return $name . ' <' . $email . '>';
    }

    /**
     * Checks the chosen lists
     *
     * listmonk needs at least one, and silently sends to nobody when a
     * list does not exist – so the ids are checked before the campaign is
     * created, not after it went out.
     */
    protected function validListIds(array $listIds): array
    {
        $valid = [];
        $known = array_column($this->lists(), 'id');

        foreach ($listIds as $id) {
            $id = (int)$id;

            if (in_array($id, $known, true) === false) {
                continue;
            }

            if (in_array($id, $valid, true) === false) {
                $valid[] = $id;
            }
        }

        if ($valid === []) {
            throw new \Exception('No valid list was chosen');
        }

        return $valid;
    }

    /**
     * Calls the listmonk API and unwraps its `data` key
     */
    protected function request(string $method, string $path, array $data = []): array
    {
        [$status, $body, $decoded] = $this->call($method, $path, $data);

        if ($status >= 400) {
            throw new \Exception($this->errorMessage($status, $decoded, $body));
        }

        return is_array($decoded) === true && is_array($decoded['data'] ?? null) === true
            ? $decoded['data']
            : [];
    }

    /**
     * Calls the listmonk API and answers with the body as it came
     *
     * For the endpoints that return something other than json – the
     * campaign preview answers with plain html.
     */
    protected function requestRaw(string $method, string $path, array $data = []): string
    {
        [$status, $body, $decoded] = $this->call($method, $path, $data);

        if ($status >= 400) {
            throw new \Exception($this->errorMessage($status, $decoded, $body));
        }

        return $body;
    }

    /**
     * Calls the listmonk API
     *
     * Answers with the status, the raw body and the decoded json, so both
     * request methods can decide how to read the answer.
     */
    protected function call(string $method, string $path, array $data = []): array
    {
        $url = rtrim((string)$this->option('url'), '/') . $path;

        $ch = curl_init($url);

        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CUSTOMREQUEST  => $method,
            CURLOPT_TIMEOUT        => 60,
            // listmonk takes HTTP Basic, with the API user as username
            // and the token as password
            CURLOPT_USERPWD        => $this->option('username', 'api')
                . ':' . $this->option('token'),
            CURLOPT_HTTPAUTH       => CURLAUTH_BASIC,
            CURLOPT_HTTPHEADER     => [
                'Content-Type: application/json',
                'Accept: application/json',
            ],
        ]);

        if ($method !== 'GET') {
            curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($data));
        }

        $body   = curl_exec($ch);
        $status = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $error  = curl_error($ch);

        curl_close($ch);

        if ($body === false) {
            throw new \Exception('listmonk request failed: ' . $error);
        }

        return [$status, (string)$body, json_decode((string)$body, true)];
    }

    /**
     * A readable message out of listmonk's error response
     */
    protected function errorMessage(int $status, mixed $decoded, string $body): string
    {
        $message = is_array($decoded) === true
            ? ($decoded['error'] ?? $decoded['message'] ?? null)
            : null;

        if (is_array($message) === true) {
            $message = implode(', ', array_filter(array_map(
                fn ($value) => trim((string)$value),
                $message
            )));
        }

        if (empty($message) === false) {
            return 'listmonk responded with ' . $status . ': ' . $message;
        }

        return 'listmonk responded with ' . $status . ': ' . substr($body, 0, 300);
    }
}
