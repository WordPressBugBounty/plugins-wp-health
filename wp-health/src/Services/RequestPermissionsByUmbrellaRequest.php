<?php
namespace WPUmbrella\Services;

use WPUmbrella\Core\UmbrellaRequest;

class RequestPermissionsByUmbrellaRequest
{
    /**
     * @param UmbrellaRequest $request
     * @return boolean
     */
    public function isSignatureAuthorized(UmbrellaRequest $request)
    {
        return $this->isSignatureValid($request);
    }

    public function isOnlyTokenAuthorized(UmbrellaRequest $request)
    {
        if ($this->isSignatureValid($request)) {
            $this->recordShadow($request, true);
            return true;
        }

        if (wp_umbrella_is_signature_only()) {
            return false;
        }

        $authorized = $this->isOnlyTokenFallbackValid($request);
        if ($authorized) {
            $this->recordShadow($request, false);
        }

        return $authorized;
    }

    /**
     * @param UmbrellaRequest $request
     * @return boolean
     */
    protected function isOnlyTokenFallbackValid(UmbrellaRequest $request)
    {
        $bearer = $request->getAuthorizationBearer();
        if ($bearer !== null) {
            if ($this->isBearerHashSecretValid($bearer)) {
                return true;
            }
            if ($this->isApiKeyValid($bearer)) {
                return true;
            }
        }

        $token = $request->getToken();
        return $this->isApiKeyValid($token);
    }

    /**
     * @param UmbrellaRequest $request
     * @return boolean
     */
    public function isFullyAuthorized(UmbrellaRequest $request)
    {
        if ($this->isSignatureValid($request)) {
            $this->recordShadow($request, true);
            return true;
        }

        if ($request->isLoginRoute() && $this->isLoginSignatureValid($request)) {
            $this->recordShadow($request, true);
            return true;
        }

        if (wp_umbrella_is_signature_only()) {
            return false;
        }

        $authorized = $this->isFullFallbackValid($request);
        if ($authorized) {
            $this->recordShadow($request, false);
        }

        return $authorized;
    }

    /**
     * @param UmbrellaRequest $request
     * @param boolean $signed
     */
    protected function recordShadow(UmbrellaRequest $request, $signed)
    {
        try {
            if ($signed) {
                $event = 'signature';
            } elseif (wp_umbrella_get_service('SignedRequestVerifier')->hasSignatureHeaders($request->getHeaders())) {
                $event = 'fallback_invalid';
            } else {
                $event = 'fallback_unsigned';
            }

            wp_umbrella_get_service('AuthShadow')->record($event, (string) $request->getAction());
        } catch (\Throwable $e) {
        }
    }

    /**
     * @param UmbrellaRequest $request
     * @return boolean
     */
    protected function isFullFallbackValid(UmbrellaRequest $request)
    {
        $action = $request->getAction();
        $options = ['with_cache' => $action !== '/v1/validation-application-token'];

        $bearer = $request->getAuthorizationBearer();
        if ($bearer === null) {
            $bearer = wp_umbrella_get_service('BearerTokenExtractor')->fromHeaderValue(
                $request->getParam('x-authorization')
            );
        }
        if ($bearer !== null && $this->isBearerHashSecretValid($bearer, $options)) {
            return true;
        }

        $token = $request->getToken();
        $secretToken = $request->getSecretToken();

        if ($request->isLoginRoute()) {
            if (!$secretToken) {
                $secretToken = $request->getParam('x-secret-token');
            }
            if (!$secretToken) {
                $secretToken = $request->getParam('x-auth-token');
            }
            if (!$token) {
                $token = $request->getParam('x-umbrella');
            }
        }

        return $this->isFullAuthValid($token, $secretToken, $options);
    }

    /**
     * @param string|null $token
     * @return boolean
     */
    protected function isSignatureValid(UmbrellaRequest $request)
    {
        $verifier = wp_umbrella_get_service('SignedRequestVerifier');

        if (!$verifier->hasSignatureHeaders($request->getHeaders())) {
            if (!$request->getParam('x-umb-login-sig')) {
                wp_umbrella_debug_log(
                    'auth ' . strtoupper($request->getMethod()) . ' ' . $request->getRequestPath()
                    . ': no signature headers, key_state=' . wp_umbrella_get_key_state()
                );
            }
            return false;
        }

        return $verifier->verify(
            $request->getHeaders(),
            $request->getMethod(),
            $request->getRequestPath(),
            $request->getRawBody(),
            $request->getRequestQuery(),
            $request->getActionHeader()
        );
    }

    protected function isLoginSignatureValid(UmbrellaRequest $request)
    {
        $signature = $request->getParam('x-umb-login-sig');
        if (!$signature) {
            return false;
        }

        return wp_umbrella_get_service('SignedRequestVerifier')->verifyLogin(
            $request->getParam('user_id'),
            $signature,
            $request->getParam('x-umb-login-ts'),
            $request->getParam('x-umb-login-nonce'),
            $request->getParam('x-umb-login-keyid')
        );
    }

    protected function isApiKeyValid($token)
    {
        $response = wp_umbrella_get_service('ApiWordPressPermission')->isTokenAuthorized($token);
        if (!isset($response['authorized'])) {
            return false;
        }
        return $response['authorized'];
    }

    /**
     * @param string|null $token
     * @param string|null $secretToken
     * @param array $options
     * @return boolean
     */
    protected function isFullAuthValid($token, $secretToken, $options)
    {
        $response = wp_umbrella_get_service('ApiWordPressPermission')->isFullyAuthorized($token, $secretToken, $options);
        if (!isset($response['authorized'])) {
            return false;
        }
        return $response['authorized'];
    }

    protected function isBearerHashSecretValid($bearer, $options = [])
    {
        if (empty($bearer)) {
            return false;
        }
        $hashedBearer = wp_umbrella_get_service('WordPressContext')->getHash($bearer);
        $response = wp_umbrella_get_service('ApiWordPressPermission')->isSecretTokenAuthorized($hashedBearer, $options);
        if (!isset($response['authorized'])) {
            return false;
        }
        return $response['authorized'];
    }
}
