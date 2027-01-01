# CMS აგენტების სტატუსი — 2027-01-01

წყარო: AgentDesk LABELS/TASKS, AgentFacts, AgentReviewPage, AgentBriefing, AgentDeskTest და AI_AGENTS_AUDIT.md. ყველა როლს აქვს საერთო Backend, პანელი, provider API, აგრეგირებული მონაცემები, როლის prompt, ადმინისტრაციული წვდომა და ადამიანის განხილვა. ცალკე ავტონომიური პროცესები ან ინსტრუმენტები არ დადასტურებულა. საერთო scheduler მხოლოდ management-ის შეჯამებას ქმნის. ისტორიული mock ტესტები არ უდრის რეალურ ინტეგრაციას. ამ სესიაში ტესტები არ გაშვებულა.

| ID | სახელი | Backend / UI / API | ტესტი | ბლოკერი / შემდეგი ნაბიჯი | სტატუსი |
|---|---|---|---|---|---|
| inventory | მარაგი | AgentDesk / AgentFacts / AgentReviewPage | AgentDeskTest საერთო სცენარები | რეალური ნაშთი; რეალური მოდელის ტესტი | ნაწილობრივ შესრულებული |
| procurement | შესყიდვები | AgentDesk / AgentFacts / AgentReviewPage | AgentDeskTest საერთო სცენარები | მომწოდებლის პირობები; რეალური მოდელის ტესტი | ნაწილობრივ შესრულებული |
| supplier | მომწოდებლები | AgentDesk / AgentFacts / AgentReviewPage | AgentDeskTest საერთო სცენარები | ვადები; რეალური მოდელის ტესტი | ნაწილობრივ შესრულებული |
| pricing | ფასები | AgentDesk / AgentFacts / AgentReviewPage | AgentDeskTest საერთო სცენარები | დამტკიცებული ფასები; რეალური მოდელის ტესტი | ნაწილობრივ შესრულებული |
| catalog | კატალოგი | AgentDesk / AgentFacts / AgentReviewPage | AgentDeskTest საერთო სცენარები | SKU სიზუსტე; რეალური მოდელის ტესტი | ნაწილობრივ შესრულებული |
| warranty | გარანტია | AgentDesk / AgentFacts / AgentReviewPage | AgentDeskTest საერთო სცენარები | ფაქტობრივი დაფარვა; რეალური მოდელის ტესტი | ნაწილობრივ შესრულებული |
| packages | პაკეტები | AgentDesk / AgentFacts / AgentReviewPage | AgentDeskTest საერთო სცენარები | სერვისის ტიპი; რეალური მოდელის ტესტი | ნაწილობრივ შესრულებული |
| planning | კამერების გეგმები | AgentDesk / AgentFacts / AgentReviewPage | AgentDeskTest საერთო სცენარები | დატვირთვა; რეალური მოდელის ტესტი | ნაწილობრივ შესრულებული |
| knowledge | ცოდნის ბაზა | AgentDesk / AgentFacts / AgentReviewPage | AgentDeskTest საერთო სცენარები | რედაქტორის შეფასება; რეალური მოდელის ტესტი | ნაწილობრივ შესრულებული |
| quality | AI ხარისხი | AgentDesk / AgentFacts / AgentReviewPage | AgentDeskTest საერთო სცენარები | ხელით შეფასება; რეალური მოდელის ტესტი | ნაწილობრივ შესრულებული |
| sales | გაყიდვები | AgentDesk / AgentFacts / AgentReviewPage | AgentDeskTest საერთო სცენარები | CRM მიღება; რეალური მოდელის ტესტი | ნაწილობრივ შესრულებული |
| technical | ინჟინერია | AgentDesk / AgentFacts / AgentReviewPage | AgentDeskTest საერთო სცენარები | ადგილზე დაფარვა; რეალური მოდელის ტესტი | ნაწილობრივ შესრულებული |
| quotation | ხარჯთაღრიცხვა | AgentDesk / AgentFacts / AgentReviewPage | AgentDeskTest საერთო სცენარები | კომერციული პირობები; რეალური მოდელის ტესტი | ნაწილობრივ შესრულებული |
| finance | ფინანსები | AgentDesk / AgentFacts / AgentReviewPage | AgentDeskTest საერთო სცენარები | ბუღალტრული შეჯერება; რეალური მოდელის ტესტი | ნაწილობრივ შესრულებული |
| marketing | მარკეტინგი | AgentDesk / AgentFacts / AgentReviewPage | AgentDeskTest საერთო სცენარები | ატრიბუცია; რეალური მოდელის ტესტი | ნაწილობრივ შესრულებული |
| seo | SEO | AgentDesk / AgentFacts / AgentReviewPage | AgentDeskTest საერთო სცენარები | Search Console; რეალური მოდელის ტესტი | ნაწილობრივ შესრულებული |
| competitor | კონკურენტები | AgentDesk / AgentFacts / AgentReviewPage | AgentDeskTest საერთო სცენარები | წყაროების შედარება; რეალური მოდელის ტესტი | ნაწილობრივ შესრულებული |
| crm | CRM | AgentDesk / AgentFacts / AgentReviewPage | AgentDeskTest საერთო სცენარები | გარე მიღება; რეალური მოდელის ტესტი | ნაწილობრივ შესრულებული |
| support | მხარდაჭერა | AgentDesk / AgentFacts / AgentReviewPage | AgentDeskTest საერთო სცენარები | დიაგნოზი; რეალური მოდელის ტესტი | ნაწილობრივ შესრულებული |
| management | მართვა | AgentDesk / AgentFacts / AgentReviewPage | AgentDeskTest საერთო სცენარები | scheduler და დატვირთვა; რეალური მოდელის ტესტი | ნაწილობრივ შესრულებული |

20/20 როლი იდენტიფიცირებულია; 0/20 რეალური E2E დადასტურება ამ სესიაში. კერძო 16+4 პროფილი ცალკე სისტემაა, B04 ღიაა. ლოკალური clone DNS შეცდომით დასრულდა; Composer არ მოიძებნა. ბოლო ინდივიდუალური commit-ები და მიმდინარე HEAD დამატებით დასადგენია.
