# TimeCapsule на AWS Fargate

```mermaid
flowchart LR
    Dev["Git push"] --> CI["GitHub Actions"]
    CI --> Test["PHP lint и PostgreSQL smoke test"]
    Test --> Release["Выпуск из main"]
    Release -->|"OIDC"| STS["AWS STS"]
    Release -->|"Неизменяемый тег"| ECR["Приватный ECR"]
    Release -->|"Миграция и новая ревизия"| ECS["ECS Fargate"]
    ECR --> ECS
    Browser["Браузер"] --> ALB["ALB · цели IP · /health"]
    ALB --> ECS
    ECS --> A["Задача · зона a"]
    ECS --> B["Задача · зона b"]
    A & B --> RDS["PostgreSQL в RDS"]
    A & B --> S3["Вложения в S3"]
    A & B --> DDB["Сессии DynamoDB"]
    A & B --> SNS["SNS · capsule.sealed"]
    SNS --> SQS["SQS · очередь писем"]
    SQS --> Mailer["Lambda mailer"]
    SQS -.-> DLQ["DLQ"]
    Mailer --> RDS
    Scheduler["EventBridge Scheduler"] --> Opener["Lambda opener"]
    Opener --> RDS
    Opener -->|"Результат успешного вызова"| SNS
    SNS --> Email["Письмо об открытии"]
```

Роль выполнения читает образ и пароль и пишет журналы. Отдельная роль задачи даёт коду доступ к S3, DynamoDB и SNS. Новая ревизия получает трафик после прохождения проверки ALB.
