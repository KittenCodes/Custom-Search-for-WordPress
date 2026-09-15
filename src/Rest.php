<?php
namespace SO\CustomSearch;

final class Rest
{
    public function register(): void
    {
        add_action('rest_api_init', function () {
            register_rest_route('socs/v1', '/search', [
                'methods' => 'GET', 'callback' => [$this, 'search'],
                'permission_callback' => static fn() => current_user_can('manage_options') || !empty(Settings::get()['public']),
                'args' => [
                    'q' => ['required' => true, 'type' => 'string', 'sanitize_callback' => 'sanitize_text_field'],
                    'language' => ['type' => 'string', 'sanitize_callback' => 'sanitize_text_field'],
                    'page' => ['type' => 'integer', 'minimum' => 1, 'default' => 1],
                    'per_page' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 50, 'default' => 10],
                ],
            ]);
            foreach (['status' => 'GET', 'rebuild' => 'POST', 'batch' => 'POST'] as $action => $method) {
                register_rest_route('socs/v1', '/' . $action, [
                    'methods' => $method, 'permission_callback' => static fn() => current_user_can('manage_options'),
                    'callback' => function () use ($action) {
                        try {
                            if ($action === 'rebuild') { (new Indexer())->start(); }
                            if ($action === 'batch') { (new Indexer())->batch(); }
                            return $this->response(Storage::stats());
                        } catch (\Throwable $error) {
                            return new \WP_Error('socs_index_error', $error->getMessage(), ['status' => 500]);
                        }
                    },
                ]);
            }
        });
    }

    public function search(\WP_REST_Request $request)
    {
        try {
            if (get_option('socs_rebuild_requested') || !empty(get_option('socs_build', [])['running'])) {
                return new \WP_Error('socs_index_building', 'The search index is rebuilding. Please try again when it finishes.', ['status' => 503]);
            }
            return $this->response((new Search())->run($request['q'], $request['language'] ?? '', $request['page'], $request['per_page']));
        } catch (\InvalidArgumentException $error) {
            return new \WP_Error('socs_language', $error->getMessage(), ['status' => 400]);
        } catch (\Throwable $error) {
            return new \WP_Error('socs_search_error', 'Search is temporarily unavailable. Please try again.', ['status' => 503]);
        }
    }

    private function response(array $data): \WP_REST_Response
    {
        $response = new \WP_REST_Response($data);
        $response->header('Cache-Control', 'private, no-store');
        return $response;
    }
}
