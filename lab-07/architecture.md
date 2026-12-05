# Архитектура TimeCapsule

```mermaid
flowchart TB
    Client["Браузер"] --> ALB["Application Load Balancer"]
    ALB --> App["EC2 Auto Scaling в двух зонах"]
    App --> S3["S3: вложения"]
    App --> Sessions["DynamoDB: сессии"]
    App --> RDS["PostgreSQL в RDS"]
    App -->|"capsule.sealed"| SNS["SNS: timecapsule-dev-events"]
    SNS -->|"capsule.sealed"| Queue["SQS: очередь писем"]
    Queue --> Mailer["Lambda: mailer"]
    Queue -.->|"После исчерпания попыток"| DLQ["SQS: DLQ писем"]
    Mailer --> RDS
    Schedule["EventBridge Scheduler"] -->|"Раз в минуту"| Opener["Lambda: opener"]
    Opener --> RDS
    Opener -->|"Назначение успешного вызова"| SNS
    SNS -->|"Только открытые капсулы"| Email["Почта"]
```

Web-серверы используют роль приложения для публикации в тему SNS. Функции mailer и opener в приватных подсетях подключаются к RDS по TLS. SQS опрашивает служба Lambda. Она же доставляет результат opener в SNS, поэтому для этих операций функциям не нужен маршрут в интернет.

[Форматы событий](../docs/events.md) · [ADR-0006](../docs/adr/0006-background-jobs.md)
