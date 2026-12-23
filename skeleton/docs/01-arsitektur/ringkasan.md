# Arsitektur

Alur request:

```
public/index.php
  -> Application (bootstrap, load config)
  -> Service Provider: register(), lalu boot()
  -> HttpKernel
  -> Middleware global (session, CSRF)
  -> Router
  -> Middleware route (auth, ...)
  -> Controller / Closure
  -> Response -> send -> terminate()
```

Lapisan:

| Lapisan | Isi |
| --- | --- |
| Core | Container, Config, Env, Events, Log, Crypto |
| HTTP | Request, Response, Router, Middleware, Exception |
| Console | CLI, generator, command |
| Data | Connection, Query Builder, Schema, Migration, Model |
| Fitur | View, Validation, Session, Auth, Cache, Queue, Scheduler, AI |

Aturan utama: lapisan bawah tidak boleh mengenal lapisan atas.
