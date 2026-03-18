FROM node:22-bookworm

WORKDIR /app
COPY . /app

CMD ["node", "--experimental-strip-types", "tests/typescript/run.ts"]
