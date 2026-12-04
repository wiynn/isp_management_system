--
-- PostgreSQL database dump
--

\restrict CUjhLdRikTU15xUcqnNPgDkmovY8FPZDw3AsmOaPDwzZKTDnCgRgkgoMIDxd4c2

-- Dumped from database version 18.6
-- Dumped by pg_dump version 18.6

-- Started on 2026-10-31 00:12:58

SET statement_timeout = 0;
SET lock_timeout = 0;
SET idle_in_transaction_session_timeout = 0;
SET transaction_timeout = 0;
SET client_encoding = 'UTF8';
SET standard_conforming_strings = on;
SELECT pg_catalog.set_config('search_path', '', false);
SET check_function_bodies = false;
SET xmloption = content;
SET client_min_messages = warning;
SET row_security = off;

SET default_tablespace = '';

SET default_table_access_method = heap;

--
-- TOC entry 222 (class 1259 OID 16407)
-- Name: promos; Type: TABLE; Schema: public; Owner: postgres
--

CREATE TABLE public.promos (
    promos_id integer CONSTRAINT promos_id_not_null NOT NULL,
    name character varying(100) NOT NULL,
    speed_mbps integer NOT NULL,
    price numeric(10,2) NOT NULL,
    description text
);


ALTER TABLE public.promos OWNER TO postgres;

--
-- TOC entry 221 (class 1259 OID 16406)
-- Name: promos_id_seq; Type: SEQUENCE; Schema: public; Owner: postgres
--

CREATE SEQUENCE public.promos_id_seq
    AS integer
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


ALTER SEQUENCE public.promos_id_seq OWNER TO postgres;

--
-- TOC entry 4965 (class 0 OID 0)
-- Dependencies: 221
-- Name: promos_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: postgres
--

ALTER SEQUENCE public.promos_id_seq OWNED BY public.promos.promos_id;


--
-- TOC entry 224 (class 1259 OID 16420)
-- Name: subscriptions; Type: TABLE; Schema: public; Owner: postgres
--

CREATE TABLE public.subscriptions (
    subscriptions_id integer CONSTRAINT subscriptions_id_not_null NOT NULL,
    user_id integer NOT NULL,
    promo_id integer NOT NULL,
    monthly_bill numeric(10,2) NOT NULL,
    due_date date NOT NULL,
    grace_days integer DEFAULT 0,
    grace_notice_sent boolean DEFAULT false,
    disconnection_notice_sent boolean DEFAULT false,
    status character varying(20) DEFAULT 'Active'::character varying
);


ALTER TABLE public.subscriptions OWNER TO postgres;

--
-- TOC entry 223 (class 1259 OID 16419)
-- Name: subscriptions_id_seq; Type: SEQUENCE; Schema: public; Owner: postgres
--

CREATE SEQUENCE public.subscriptions_id_seq
    AS integer
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


ALTER SEQUENCE public.subscriptions_id_seq OWNER TO postgres;

--
-- TOC entry 4966 (class 0 OID 0)
-- Dependencies: 223
-- Name: subscriptions_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: postgres
--

ALTER SEQUENCE public.subscriptions_id_seq OWNED BY public.subscriptions.subscriptions_id;


--
-- TOC entry 226 (class 1259 OID 16445)
-- Name: transactions; Type: TABLE; Schema: public; Owner: postgres
--

CREATE TABLE public.transactions (
    transaction_id integer CONSTRAINT transactions_id_not_null NOT NULL,
    user_id integer NOT NULL,
    amount numeric(10,2) NOT NULL,
    payment_method character varying(20) NOT NULL,
    reference_number character varying(100) NOT NULL,
    status character varying(15) DEFAULT 'Pending'::character varying,
    created_at timestamp without time zone DEFAULT CURRENT_TIMESTAMP,
    payment_proof text,
    CONSTRAINT transactions_payment_method_check CHECK (((payment_method)::text = ANY ((ARRAY['GCash'::character varying, 'Maya'::character varying, 'Over-The-Counter'::character varying])::text[]))),
    CONSTRAINT transactions_status_check CHECK (((status)::text = ANY ((ARRAY['Pending'::character varying, 'Completed'::character varying, 'Failed'::character varying])::text[])))
);


ALTER TABLE public.transactions OWNER TO postgres;

--
-- TOC entry 225 (class 1259 OID 16444)
-- Name: transactions_id_seq; Type: SEQUENCE; Schema: public; Owner: postgres
--

CREATE SEQUENCE public.transactions_id_seq
    AS integer
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


ALTER SEQUENCE public.transactions_id_seq OWNER TO postgres;

--
-- TOC entry 4967 (class 0 OID 0)
-- Dependencies: 225
-- Name: transactions_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: postgres
--

ALTER SEQUENCE public.transactions_id_seq OWNED BY public.transactions.transaction_id;


--
-- TOC entry 220 (class 1259 OID 16389)
-- Name: users; Type: TABLE; Schema: public; Owner: postgres
--

CREATE TABLE public.users (
    user_id integer CONSTRAINT users_id_not_null NOT NULL,
    firstname character varying(100) DEFAULT NULL::character varying,
    lastname character varying(100) DEFAULT NULL::character varying,
    fullname character varying(100) NOT NULL,
    email character varying(100) NOT NULL,
    password character varying(255) NOT NULL,
    role character varying(10) DEFAULT 'client'::character varying,
    status character varying(20) DEFAULT 'Active'::character varying,
    created_at timestamp without time zone DEFAULT CURRENT_TIMESTAMP,
    phone character varying(20) DEFAULT NULL::character varying,
    address text,
    verification_token character varying(255) DEFAULT NULL::character varying,
    is_verified boolean DEFAULT false,
    reset_token character varying(255) DEFAULT NULL::character varying,
    reset_token_expires timestamp without time zone,
    CONSTRAINT users_role_check CHECK (((role)::text = ANY ((ARRAY['client'::character varying, 'admin'::character varying])::text[]))),
    CONSTRAINT users_status_check CHECK (((status)::text = ANY ((ARRAY['Active'::character varying, 'Overdue'::character varying, 'Disconnected'::character varying])::text[])))
);


ALTER TABLE public.users OWNER TO postgres;

--
-- TOC entry 219 (class 1259 OID 16388)
-- Name: users_id_seq; Type: SEQUENCE; Schema: public; Owner: postgres
--

CREATE SEQUENCE public.users_id_seq
    AS integer
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


ALTER SEQUENCE public.users_id_seq OWNER TO postgres;

--
-- TOC entry 4968 (class 0 OID 0)
-- Dependencies: 219
-- Name: users_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: postgres
--

ALTER SEQUENCE public.users_id_seq OWNED BY public.users.user_id;


--
-- TOC entry 4778 (class 2604 OID 16410)
-- Name: promos promos_id; Type: DEFAULT; Schema: public; Owner: postgres
--

ALTER TABLE ONLY public.promos ALTER COLUMN promos_id SET DEFAULT nextval('public.promos_id_seq'::regclass);


--
-- TOC entry 4779 (class 2604 OID 16423)
-- Name: subscriptions subscriptions_id; Type: DEFAULT; Schema: public; Owner: postgres
--

ALTER TABLE ONLY public.subscriptions ALTER COLUMN subscriptions_id SET DEFAULT nextval('public.subscriptions_id_seq'::regclass);


--
-- TOC entry 4784 (class 2604 OID 16448)
-- Name: transactions transaction_id; Type: DEFAULT; Schema: public; Owner: postgres
--

ALTER TABLE ONLY public.transactions ALTER COLUMN transaction_id SET DEFAULT nextval('public.transactions_id_seq'::regclass);


--
-- TOC entry 4770 (class 2604 OID 16392)
-- Name: users user_id; Type: DEFAULT; Schema: public; Owner: postgres
--

ALTER TABLE ONLY public.users ALTER COLUMN user_id SET DEFAULT nextval('public.users_id_seq'::regclass);


--
-- TOC entry 4955 (class 0 OID 16407)
-- Dependencies: 222
-- Data for Name: promos; Type: TABLE DATA; Schema: public; Owner: postgres
--

COPY public.promos (promos_id, name, speed_mbps, price, description) FROM stdin;
1	Basic Plan	25	999.00	Ideal for light browsing and streaming
2	Family Plan	50	1499.00	Great for multi-device households
3	Pro Speed Boost	100	2199.00	High-speed fiber for gaming & work
\.


--
-- TOC entry 4957 (class 0 OID 16420)
-- Dependencies: 224
-- Data for Name: subscriptions; Type: TABLE DATA; Schema: public; Owner: postgres
--

COPY public.subscriptions (subscriptions_id, user_id, promo_id, monthly_bill, due_date, grace_days, grace_notice_sent, disconnection_notice_sent, status) FROM stdin;
1	3	3	2199.00	2027-01-27	5	f	f	Active
\.


--
-- TOC entry 4959 (class 0 OID 16445)
-- Dependencies: 226
-- Data for Name: transactions; Type: TABLE DATA; Schema: public; Owner: postgres
--

COPY public.transactions (transaction_id, user_id, amount, payment_method, reference_number, status, created_at, payment_proof) FROM stdin;
5	3	1499.00	Maya	TXN-20261028-AF29	Completed	2026-10-28 00:44:51.700743	\N
6	3	2199.00	Over-The-Counter	TXN-20261028-13ED	Failed	2026-10-28 00:52:56.466515	\N
4	3	1499.00	GCash	TXN-20261028-715B	Failed	2026-10-28 00:44:43.826472	\N
7	3	2199.00	Maya	TXN-20261028-C8E8	Failed	2026-10-28 00:55:05.143968	proof_1793170505_3.jpg
8	3	2199.00	Maya	TXN-20261028-005A	Completed	2026-10-28 01:13:22.001883	proof_1793171602_3.jpg
9	3	2199.00	Maya	TXN-20261028-3813	Completed	2026-10-28 01:39:11.431582	proof_1793173151_3.jpg
10	3	2199.00	Maya	TXN-20261031-0D4C	Pending	2026-10-30 23:59:35.875292	proof_1793426375_3.jpg
\.


--
-- TOC entry 4953 (class 0 OID 16389)
-- Dependencies: 220
-- Data for Name: users; Type: TABLE DATA; Schema: public; Owner: postgres
--

COPY public.users (user_id, firstname, lastname, fullname, email, password, role, status, created_at, phone, address, verification_token, is_verified, reset_token, reset_token_expires) FROM stdin;
8	System	Administrator	System Administrator	admin@isp.com	$2y$12$NMzyP2e3SgSHMAseHdrlq.SBp1eJ7uwujM5rqw3VKgUYte9SWKhry	admin	Active	2026-10-28 00:29:34.848874	\N	\N	\N	f	\N	\N
3	tonton	\N	tonton	wayne@gmail.com	$2y$12$iex7aBTBuyBTJgxbRyvzS.E/HEhY.h/9J8vJAfHdrs2Om69qFLqES	client	Active	2026-10-27 23:25:58.644374	\N	\N	\N	f	\N	\N
1	wayne	mocorro	wayne mocorro	radelabellido16@gmail.com	$2y$12$x8gFXH3siA/V8UQZca2ErOyV7YX2ifpCk7Ldt4/isHmDwOS9ymnhO	client	Active	2026-10-27 23:21:24.727089	\N	\N	\N	f	9e48826d1d7dd482a7f3627ca7145a8d	2026-10-28 03:00:23.612668
9	WAkaka	\N	WAkaka	arak@gmail.com	$2y$12$48bx3CkFUxg3KOw565fJ/OGdEP6N92C/.a88SXKfqxNuGYXwGqe6e	client	Active	2026-10-31 00:01:28.722384	09123456666	Picok	ec0cbbc10e77b0374704c9e8617ba39c	f	0ab54115217c6c2fdbd7b2badf037fb9	2026-10-31 01:01:45.624775
\.


--
-- TOC entry 4969 (class 0 OID 0)
-- Dependencies: 221
-- Name: promos_id_seq; Type: SEQUENCE SET; Schema: public; Owner: postgres
--

SELECT pg_catalog.setval('public.promos_id_seq', 3, true);


--
-- TOC entry 4970 (class 0 OID 0)
-- Dependencies: 223
-- Name: subscriptions_id_seq; Type: SEQUENCE SET; Schema: public; Owner: postgres
--

SELECT pg_catalog.setval('public.subscriptions_id_seq', 1, true);


--
-- TOC entry 4971 (class 0 OID 0)
-- Dependencies: 225
-- Name: transactions_id_seq; Type: SEQUENCE SET; Schema: public; Owner: postgres
--

SELECT pg_catalog.setval('public.transactions_id_seq', 10, true);


--
-- TOC entry 4972 (class 0 OID 0)
-- Dependencies: 219
-- Name: users_id_seq; Type: SEQUENCE SET; Schema: public; Owner: postgres
--

SELECT pg_catalog.setval('public.users_id_seq', 9, true);


--
-- TOC entry 4797 (class 2606 OID 16418)
-- Name: promos promos_pkey; Type: CONSTRAINT; Schema: public; Owner: postgres
--

ALTER TABLE ONLY public.promos
    ADD CONSTRAINT promos_pkey PRIMARY KEY (promos_id);


--
-- TOC entry 4799 (class 2606 OID 16433)
-- Name: subscriptions subscriptions_pkey; Type: CONSTRAINT; Schema: public; Owner: postgres
--

ALTER TABLE ONLY public.subscriptions
    ADD CONSTRAINT subscriptions_pkey PRIMARY KEY (subscriptions_id);


--
-- TOC entry 4801 (class 2606 OID 16459)
-- Name: transactions transactions_pkey; Type: CONSTRAINT; Schema: public; Owner: postgres
--

ALTER TABLE ONLY public.transactions
    ADD CONSTRAINT transactions_pkey PRIMARY KEY (transaction_id);


--
-- TOC entry 4793 (class 2606 OID 16405)
-- Name: users users_email_key; Type: CONSTRAINT; Schema: public; Owner: postgres
--

ALTER TABLE ONLY public.users
    ADD CONSTRAINT users_email_key UNIQUE (email);


--
-- TOC entry 4795 (class 2606 OID 16403)
-- Name: users users_pkey; Type: CONSTRAINT; Schema: public; Owner: postgres
--

ALTER TABLE ONLY public.users
    ADD CONSTRAINT users_pkey PRIMARY KEY (user_id);


--
-- TOC entry 4802 (class 2606 OID 16439)
-- Name: subscriptions subscriptions_promo_id_fkey; Type: FK CONSTRAINT; Schema: public; Owner: postgres
--

ALTER TABLE ONLY public.subscriptions
    ADD CONSTRAINT subscriptions_promo_id_fkey FOREIGN KEY (promo_id) REFERENCES public.promos(promos_id) ON DELETE CASCADE;


--
-- TOC entry 4803 (class 2606 OID 16434)
-- Name: subscriptions subscriptions_user_id_fkey; Type: FK CONSTRAINT; Schema: public; Owner: postgres
--

ALTER TABLE ONLY public.subscriptions
    ADD CONSTRAINT subscriptions_user_id_fkey FOREIGN KEY (user_id) REFERENCES public.users(user_id) ON DELETE CASCADE;


--
-- TOC entry 4804 (class 2606 OID 16460)
-- Name: transactions transactions_user_id_fkey; Type: FK CONSTRAINT; Schema: public; Owner: postgres
--

ALTER TABLE ONLY public.transactions
    ADD CONSTRAINT transactions_user_id_fkey FOREIGN KEY (user_id) REFERENCES public.users(user_id) ON DELETE CASCADE;


-- Completed on 2026-10-31 00:12:58

--
-- PostgreSQL database dump complete
--

\unrestrict CUjhLdRikTU15xUcqnNPgDkmovY8FPZDw3AsmOaPDwzZKTDnCgRgkgoMIDxd4c2